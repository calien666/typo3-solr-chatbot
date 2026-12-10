<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Solr\IndexOverviewClient;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;

final class IndexOverviewClientTest extends AbstractFunctionalTestCase
{
    use WireMockTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
    }

    #[Test]
    public function pageDocumentsOfAPageAreListedWithTheirAccess(): void
    {
        $this->stubSelect([
            [
                'id' => 'a1b2/pages/2/0/0/0',
                'access' => [
                    'r:0',
                    'c:0',
                ],
                'url' => 'http://localhost/contracts',
            ],
            [
                'id' => 'a1b2/pages/2/0/0/1',
                'access' => [
                    'r:0',
                    'c:0,1',
                ],
                'url' => 'http://localhost/contracts',
            ],
        ]);

        $documents = $this->get(IndexOverviewClient::class)->pageDocuments($this->core(), 'a1b2', 2);

        $this->assertSame(['a1b2/pages/2/0/0/0', 'a1b2/pages/2/0/0/1'], array_map(static fn($document): string => $document->id, $documents));
        $this->assertSame(['r:0', 'c:0'], $documents[0]->access);
        $this->assertSame(['r:0', 'c:0,1'], $documents[1]->access);
        $parameters = $this->parametersOfOnlyRequest();
        $this->assertSame(['lucene'], $parameters['defType']);
        $this->assertSame(['20'], $parameters['rows']);
        $this->assertEqualsCanonicalizing(['type:pages', 'uid:2', 'siteHash:"a1b2"', '-isChatbotChunk_boolS:true'], $parameters['fq']);
    }

    #[Test]
    public function chunksOfAPageDocumentArePaginatedByFifty(): void
    {
        $this->stubSelect([
            [
                'id' => 'a1b2/pages/2/0/0/0/chunk/51',
                'chunkAnchor_stringS' => 'c11',
                'title' => 'Contracts › Notice period',
                'url' => 'http://localhost/contracts#c11',
                'content' => 'Drei Monate.',
            ],
        ], 51);

        $list = $this->get(IndexOverviewClient::class)->chunks($this->core(), 'a1b2/pages/2/0/0/0', 2);

        $this->assertSame(51, $list->total);
        $this->assertSame(2, $list->page);
        $this->assertSame(2, $list->pageCount());
        $this->assertSame('c11', $list->chunks[0]->anchor);
        $this->assertSame('Contracts › Notice period', $list->chunks[0]->title);
        $this->assertSame(12, $list->chunks[0]->length);
        $parameters = $this->parametersOfOnlyRequest();
        $this->assertSame(['50'], $parameters['rows']);
        $this->assertSame(['50'], $parameters['start']);
        $this->assertEqualsCanonicalizing(['isChatbotChunk_boolS:true', 'chunkPageDocument_stringS:"a1b2/pages/2/0/0/0"'], $parameters['fq']);
    }

    #[Test]
    public function pagesWithoutChunksArePaginatedByTwenty(): void
    {
        $this->stubSelect([
            [
                'uid' => 5,
                'title' => 'Empty',
                'url' => 'http://localhost/empty',
            ],
        ], 21);

        $list = $this->get(IndexOverviewClient::class)->pagesWithoutChunks($this->core(), 'a1b2', 2);

        $this->assertSame(21, $list->total);
        $this->assertSame(5, $list->pages[0]->uid);
        $this->assertSame('http://localhost/empty', $list->pages[0]->url);
        $parameters = $this->parametersOfOnlyRequest();
        $this->assertSame(['20'], $parameters['rows']);
        $this->assertSame(['20'], $parameters['start']);
        $this->assertContains('-_query_:"{!join from=chunkPageDocument_stringS to=id}isChatbotChunk_boolS:true"', $parameters['fq']);
        $this->assertContains('siteHash:"a1b2"', $parameters['fq']);
    }

    #[Test]
    public function pageNumberBelowOneReadsTheFirstPage(): void
    {
        $this->stubSelect([], 0);

        $list = $this->get(IndexOverviewClient::class)->chunks($this->core(), 'a1b2/pages/2/0/0/0', 0);

        $this->assertSame(1, $list->page);
        $this->assertSame(['0'], $this->parametersOfOnlyRequest()['start']);
    }

    private function core(): SolrCore
    {
        $mock = (string)getenv('MOCK_BASE_URL');
        return new SolrCore('core_en', $mock . '/solr/core_en/', $mock . '/solr/', '', '');
    }

    /**
     * @param list<array<string, mixed>> $docs
     */
    private function stubSelect(array $docs, ?int $numFound = null): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_en/select',
        ], [
            'status' => 200,
            'jsonBody' => [
                'response' => [
                    'numFound' => $numFound ?? count($docs),
                    'docs' => $docs,
                ],
            ],
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function parametersOfOnlyRequest(): array
    {
        $requests = $this->findRequests('GET', '/solr/core_en/select', 'urlPath');
        $this->assertCount(1, $requests);
        $parameters = [];
        foreach (explode('&', (string)parse_url($requests[0]['url'], PHP_URL_QUERY)) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parameters[rawurldecode($name)][] = rawurldecode($value);
        }
        return $parameters;
    }
}
