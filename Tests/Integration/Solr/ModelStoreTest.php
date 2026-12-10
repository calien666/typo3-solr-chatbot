<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Solr;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Behaviour of Solr 10.0's text-to-vector model store that ModelStoreClient relies on.
 */
final class ModelStoreTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
    }

    #[Test]
    public function storeRefusesASecondModelOfTheSameName(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $storeUrl = $this->solrUrl('core_de/schema/text-to-vector-model-store');
        $requestFactory->request($storeUrl . '/language-models', 'DELETE', [
            'http_errors' => false,
        ]);
        $definition = [
            'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
            'name' => 'language-models',
            'params' => [
                'baseUrl' => getenv('OLLAMA_URL') . '/v1',
                'apiKey' => 'ollama',
                'modelName' => getenv('OLLAMA_EMBEDDING_MODEL'),
            ],
        ];
        $first = $requestFactory->request($storeUrl, 'PUT', [
            'http_errors' => false,
            'json' => $definition,
        ]);
        $this->assertSame(200, $first->getStatusCode(), (string)$first->getBody());

        $second = $requestFactory->request($storeUrl, 'PUT', [
            'http_errors' => false,
            'json' => $definition,
        ]);

        $this->assertGreaterThanOrEqual(400, $second->getStatusCode(), (string)$second->getBody());
    }

    private function solrUrl(string $path): string
    {
        return sprintf('http://%s:%s/solr/%s', getenv('SOLR_HOST'), getenv('SOLR_PORT'), $path);
    }
}
