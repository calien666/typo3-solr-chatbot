<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\ModelDefinition;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\CoreWithoutModelException;
use Calien\SolrChatbot\Exception\ModelStoreNotAvailableException;
use Calien\SolrChatbot\Exception\ModelUploadFailedException;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Talks to the text-to-vector model store of a Solr core.
 */
final readonly class ModelStoreClient
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    /**
     * Stores the definition in the core, replacing a model of the same name, and reloads the core so Solr uses it.
     *
     * @return bool Whether a model of the same name existed before
     */
    public function replaceModel(SolrCore $core, ModelDefinition $definition): bool
    {
        $storeUri = $core->coreUri . 'schema/text-to-vector-model-store';
        $existing = $this->send($core, $storeUri, 'GET');
        if ($existing->getStatusCode() !== 200) {
            throw new ModelStoreNotAvailableException(
                sprintf('Solr core %s has no text-to-vector model store (HTTP %d).', $core->name, $existing->getStatusCode()),
                1796940582
            );
        }
        $replaced = in_array($definition->name, $this->modelNames((string)$existing->getBody()), true);
        if ($replaced && !$this->isSuccess($this->send($core, $storeUri . '/' . rawurlencode($definition->name), 'DELETE'))) {
            throw new ModelUploadFailedException(sprintf('Solr core %s refused to remove the old model.', $core->name), 1796940583);
        }
        $stored = $this->store($core, $storeUri, $definition);
        if (!$stored['success'] && $replaced) {
            throw new CoreWithoutModelException(
                sprintf('Solr core %s has no model now: the old one was removed, the new one was not stored (%s). Run the upload again.', $core->name, $stored['reason']),
                1796942500
            );
        }
        if (!$stored['success']) {
            throw new ModelUploadFailedException(sprintf('Solr core %s refused to store the model (%s).', $core->name, $stored['reason']), 1796940584);
        }
        $reloadUri = $core->solrUri . 'admin/cores?' . http_build_query([
            'action' => 'RELOAD',
            'core' => $core->name,
        ]);
        if (!$this->isSuccess($this->send($core, $reloadUri, 'GET'))) {
            throw new ModelUploadFailedException(sprintf('Solr core %s could not be reloaded.', $core->name), 1796940585);
        }
        return $replaced;
    }

    /**
     * @return array{success: bool, reason: string}
     */
    private function store(SolrCore $core, string $storeUri, ModelDefinition $definition): array
    {
        try {
            $response = $this->send($core, $storeUri, 'PUT', ['json' => $definition]);
        } catch (SolrCoreNotReachableException $exception) {
            return [
                'success' => false,
                'reason' => $exception->getMessage(),
            ];
        }
        return [
            'success' => $this->isSuccess($response),
            'reason' => sprintf('HTTP %d', $response->getStatusCode()),
        ];
    }

    /**
     * @return list<string>
     */
    private function modelNames(string $body): array
    {
        $decoded = json_decode($body, true);
        $names = [];
        foreach (is_array($decoded) && is_array($decoded['models'] ?? null) ? $decoded['models'] : [] as $model) {
            if (is_array($model) && is_string($model['name'] ?? null)) {
                $names[] = $model['name'];
            }
        }
        return $names;
    }

    private function isSuccess(ResponseInterface $response): bool
    {
        return $response->getStatusCode() >= 200 && $response->getStatusCode() < 300;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function send(SolrCore $core, string $uri, string $method, array $options = []): ResponseInterface
    {
        $options['http_errors'] = false;
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            return $this->requestFactory->request($uri, $method, $options);
        } catch (ClientExceptionInterface $exception) {
            throw new SolrCoreNotReachableException(sprintf('Solr core %s did not answer: %s', $core->name, $exception->getMessage()), 1796942441, $exception);
        }
    }
}
