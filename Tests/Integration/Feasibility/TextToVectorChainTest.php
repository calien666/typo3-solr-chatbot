<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Feasibility;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Feasibility of change add-embedding-model-setup, task 1.1: Solr 10.0 with the EXT:solr 14 configset creates
 * vectors through Ollama's OpenAI-compatible API, using LangChain4j's OpenAiEmbeddingModel.
 */
final class TextToVectorChainTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
    }

    #[Test]
    public function ollamaEmbeddingsHaveTheDimensionOfTheVectorField(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $embedding = $this->decode((string)$requestFactory->request(getenv('OLLAMA_URL') . '/v1/embeddings', 'POST', [
            'json' => [
                'model' => getenv('OLLAMA_EMBEDDING_MODEL'),
                'input' => 'How long is the notice period?',
            ],
        ])->getBody());
        $fieldType = $this->decode((string)$requestFactory->request($this->solrUrl('core_en/schema/fieldtypes/knn_vector'))->getBody());

        $this->assertCount((int)$fieldType['fieldType']['vectorDimension'], $embedding['data'][0]['embedding']);
    }

    #[Test]
    public function documentIndexedThroughTheChainIsFoundByAVectorQuery(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store/language-models'), 'DELETE', [
            'http_errors' => false,
        ]);
        $upload = $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store'), 'PUT', [
            'json' => [
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'name' => 'language-models',
                'params' => [
                    'baseUrl' => getenv('OLLAMA_URL') . '/v1',
                    'apiKey' => 'ollama',
                    'modelName' => getenv('OLLAMA_EMBEDDING_MODEL'),
                    'timeout' => 60,
                    'maxRetries' => 1,
                ],
            ],
        ]);
        $this->assertSame(200, $upload->getStatusCode());
        // A changed model store is only used after the core was reloaded.
        $requestFactory->request(sprintf('http://%s:%s/solr/admin/cores?action=RELOAD&core=core_en', getenv('SOLR_HOST'), getenv('SOLR_PORT')));

        $update = $requestFactory->request($this->solrUrl('core_en/update?update.chain=textToVector&commit=true'), 'POST', [
            'json' => [
                [
                    'id' => 'feasibility/1',
                    'appKey' => 'EXT:solr_chatbot',
                    'type' => 'feasibility',
                    'title' => 'Notice period',
                    'vectorContent' => 'The notice period of the contract is three months to the end of a quarter.',
                ],
            ],
        ]);
        $this->assertSame(200, $update->getStatusCode());

        // The select handler defaults to edismax, which ignores local params in q.
        $query = '{!knn_text_to_vector model=language-models f=vector topK=1}How long is the notice period?';
        $result = $this->decode((string)$requestFactory->request(
            $this->solrUrl('core_en/select?defType=lucene&fl=id&fq=type:feasibility&q=' . rawurlencode($query))
        )->getBody());

        $this->assertSame('feasibility/1', $result['response']['docs'][0]['id'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        return $decoded;
    }

    private function solrUrl(string $path): string
    {
        return sprintf('http://%s:%s/solr/%s', getenv('SOLR_HOST'), getenv('SOLR_PORT'), $path);
    }
}
