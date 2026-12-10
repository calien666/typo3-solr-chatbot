<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional;

use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Stubs and request journal of the shared WireMock server. Call resetWireMock() in setUp().
 */
trait WireMockTrait
{
    private function resetWireMock(): void
    {
        $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/reset', 'POST');
    }

    /**
     * @param array<string, mixed> $request
     * @param array<string, mixed> $response
     */
    private function stub(array $request, array $response): void
    {
        $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/mappings', 'POST', [
            'json' => [
                'request' => $request,
                'response' => $response,
            ],
        ]);
    }

    /**
     * @param string $matcher WireMock's URL matcher: "url" compares path and query, "urlPath" the path only
     * @return list<array{url: string, body: string, loggedDate: int}>
     */
    private function findRequests(string $method, string $url, string $matcher = 'url'): array
    {
        $response = $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/requests/find', 'POST', [
            'json' => [
                'method' => $method,
                $matcher => $url,
            ],
        ]);
        $decoded = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        $this->assertIsArray($decoded['requests']);
        $requests = [];
        foreach ($decoded['requests'] as $request) {
            $this->assertIsArray($request);
            $requests[] = [
                'url' => (string)($request['url'] ?? ''),
                'body' => (string)($request['body'] ?? ''),
                'loggedDate' => (int)($request['loggedDate'] ?? 0),
            ];
        }
        return $requests;
    }
}
