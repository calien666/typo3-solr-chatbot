<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Feasibility;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Feasibility of change add-index-overview-module, task 1.1: Solr 10.0 answers neither a range nor an existence query
 * on the dense vector field, and the field is not stored, so the overview cannot tell which chunks have a vector.
 * Fails once a Solr version supports such a query.
 */
final class VectorPresenceQueryTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '') {
            $this->markTestSkipped('SOLR_HOST is not set; run the suite through Build/Scripts/runTests.sh.');
        }
    }

    protected function tearDown(): void
    {
        if ((string)getenv('SOLR_HOST') !== '') {
            $this->get(RequestFactory::class)->request($this->solrUrl('core_en/update?commit=true'), 'POST', [
                'json' => [
                    'delete' => [
                        'query' => 'type:feasibility-vector',
                    ],
                ],
            ]);
        }
        parent::tearDown();
    }

    #[Test]
    public function rangeAndExistenceQueriesOnTheVectorFieldAreRefused(): void
    {
        $requestFactory = $this->get(RequestFactory::class);
        $fieldType = $this->decode((string)$requestFactory->request($this->solrUrl('core_en/schema/fieldtypes/knn_vector'))->getBody());
        $dimension = (int)$fieldType['fieldType']['vectorDimension'];
        $update = $requestFactory->request($this->solrUrl('core_en/update?commit=true'), 'POST', [
            'http_errors' => false,
            'json' => [
                [
                    'id' => 'feasibility-vector/with',
                    'appKey' => 'EXT:solr_chatbot',
                    'type' => 'feasibility-vector',
                    'vector' => array_fill(0, $dimension, 0.5),
                ],
                [
                    'id' => 'feasibility-vector/without',
                    'appKey' => 'EXT:solr_chatbot',
                    'type' => 'feasibility-vector',
                ],
            ],
        ]);
        $this->assertSame(200, $update->getStatusCode(), (string)$update->getBody());

        foreach (['vector:[* TO *]', 'vector:*'] as $query) {
            $response = $requestFactory->request(
                $this->solrUrl('core_en/select?defType=lucene&rows=0&fq=type:feasibility-vector&q=' . rawurlencode($query)),
                'GET',
                [
                    'http_errors' => false,
                ]
            );

            $this->assertSame(400, $response->getStatusCode(), $query . ': ' . (string)$response->getBody());
        }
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
