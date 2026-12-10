<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Feasibility;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Feasibility of change add-embedding-model-setup, task 1.3: measures what a vector adds to the index per chunk.
 *
 * The same chunks are written once without and once through the textToVector chain; the difference of the index
 * growth is the cost of the vectors. The result is written to STDERR and recorded in DEVELOPER.md.
 */
final class IndexGrowthTest extends AbstractFunctionalTestCase
{
    private const CHUNKS = 200;

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->uploadEmbeddingModel();
        $this->deleteGrowthDocuments();
    }

    protected function tearDown(): void
    {
        if ((string)getenv('SOLR_HOST') !== '') {
            $this->deleteGrowthDocuments();
        }
        parent::tearDown();
    }

    #[Test]
    public function vectorCostPerChunkIsTheRawVectorPlusGraph(): void
    {
        $dimension = $this->vectorDimension();
        $sizeBefore = $this->optimizedIndexSize();
        $this->solrRequest('core_en/update?commit=true', 'POST', ['json' => $this->chunks('growth-plain')]);
        $sizeWithoutVectors = $this->optimizedIndexSize();
        $start = microtime(true);
        $this->solrRequest('core_en/update?update.chain=textToVector&commit=true', 'POST', [
            'json' => $this->chunks('growth-vector'),
        ]);
        $secondsPerChunk = (microtime(true) - $start) / self::CHUNKS;
        $sizeWithVectors = $this->optimizedIndexSize();

        $plainBytesPerChunk = ($sizeWithoutVectors - $sizeBefore) / self::CHUNKS;
        $vectorBytesPerChunk = ($sizeWithVectors - $sizeWithoutVectors) / self::CHUNKS - $plainBytesPerChunk;
        $measurement = sprintf(
            'Index growth: %d dimensions, %.0f bytes per chunk without vector, %.0f bytes per vector, %.3f s embedding per chunk.',
            $dimension,
            $plainBytesPerChunk,
            $vectorBytesPerChunk,
            $secondsPerChunk
        );
        fwrite(STDERR, PHP_EOL . $measurement . PHP_EOL);

        // The vector query returns every filtered document that has a vector, up to topK.
        $query = sprintf('{!knn_text_to_vector model=language-models f=vector topK=%d}warranty', self::CHUNKS);
        $vectorHits = $this->solrRequest('core_en/select?defType=lucene&rows=0&fq=type:growth-vector&q=' . rawurlencode($query));
        $this->assertSame(self::CHUNKS, $vectorHits['response']['numFound'], 'Not every chunk got a vector.');
        $this->assertGreaterThanOrEqual($dimension * 4 * 0.9, $vectorBytesPerChunk, $measurement);
        $this->assertLessThanOrEqual($dimension * 8, $vectorBytesPerChunk, $measurement);
    }

    /**
     * @return list<array<string, string>>
     */
    private function chunks(string $type): array
    {
        $topics = ['notice period', 'opening hours', 'delivery times', 'warranty', 'payment terms', 'data protection'];
        $chunks = [];
        for ($number = 1; $number <= self::CHUNKS; $number++) {
            $topic = $topics[$number % count($topics)];
            $chunks[] = [
                'id' => sprintf('%s/%d', $type, $number),
                'appKey' => 'EXT:solr_chatbot',
                'type' => $type,
                'title' => sprintf('Page %d › %s', $number, ucfirst($topic)),
                'vectorContent' => sprintf(
                    'Page %d › %s: Section %d explains the %s for customers in region %d, valid from year %d on.',
                    $number,
                    ucfirst($topic),
                    $number * 7,
                    $topic,
                    $number % 13,
                    2000 + $number % 27
                ),
            ];
        }
        return $chunks;
    }

    private function optimizedIndexSize(): int
    {
        $this->solrRequest('core_en/update?optimize=true&maxSegments=1&waitSearcher=true', 'POST', ['json' => []]);
        $status = $this->solrRequest('admin/cores?action=STATUS&core=core_en&wt=json');
        return (int)$status['status']['core_en']['index']['sizeInBytes'];
    }

    private function vectorDimension(): int
    {
        $fieldType = $this->solrRequest('core_en/schema/fieldtypes/knn_vector');
        return (int)$fieldType['fieldType']['vectorDimension'];
    }

    private function deleteGrowthDocuments(): void
    {
        $this->solrRequest('core_en/update?commit=true', 'POST', [
            'json' => [
                'delete' => [
                    'query' => 'type:growth-plain OR type:growth-vector',
                ],
            ],
        ]);
    }

    private function uploadEmbeddingModel(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store/language-models'), 'DELETE', [
            'http_errors' => false,
        ]);
        $requestFactory->request($this->solrUrl('core_en/schema/text-to-vector-model-store'), 'PUT', [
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
        $requestFactory->request($this->solrUrl('admin/cores?action=RELOAD&core=core_en'));
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function solrRequest(string $path, string $method = 'GET', array $options = []): array
    {
        $response = $this->get(RequestFactory::class)->request($this->solrUrl($path), $method, $options);
        $decoded = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        return $decoded;
    }

    private function solrUrl(string $path): string
    {
        return sprintf('http://%s:%s/solr/%s', getenv('SOLR_HOST'), getenv('SOLR_PORT'), $path);
    }
}
