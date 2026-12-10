<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Ollama;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Psr\Http\Client\ClientExceptionInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Asks Ollama which models it has and how long its embeddings are. Returns null when Ollama does not answer.
 */
final readonly class OllamaClient
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @return list<string>|null
     */
    public function modelNames(ChatbotConfiguration $configuration): ?array
    {
        $tags = $this->requestJson($configuration->ollamaUrl, 'api/tags', 'GET');
        if (!is_array($tags['models'] ?? null)) {
            return null;
        }
        $names = [];
        foreach ($tags['models'] as $model) {
            if (is_array($model) && is_string($model['name'] ?? null)) {
                $names[] = $model['name'];
            }
        }
        return $names;
    }

    public function embeddingDimension(ChatbotConfiguration $configuration): ?int
    {
        $embeddings = $this->requestJson($configuration->ollamaUrl, 'v1/embeddings', 'POST', [
            'json' => [
                'model' => $configuration->embeddingModel,
                'input' => 'Dimension check',
            ],
        ]);
        $embedding = $embeddings['data'][0]['embedding'] ?? null;
        return is_array($embedding) ? count($embedding) : null;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<mixed>
     */
    private function requestJson(string $ollamaUrl, string $path, string $method, array $options = []): array
    {
        $options['http_errors'] = false;
        try {
            $response = $this->requestFactory->request(rtrim($ollamaUrl, '/') . '/' . $path, $method, $options);
        } catch (ClientExceptionInterface) {
            return [];
        }
        $decoded = json_decode((string)$response->getBody(), true);
        return $response->getStatusCode() === 200 && is_array($decoded) ? $decoded : [];
    }
}
