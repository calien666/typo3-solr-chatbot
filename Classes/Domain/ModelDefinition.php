<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Embedding model for Solr's text-to-vector model store; json_encode() gives the body of the upload request.
 */
final readonly class ModelDefinition implements \JsonSerializable
{
    public function __construct(
        public string $class,
        public string $name,
        public string $baseUrl,
        public string $apiKey,
        public string $modelName,
    ) {}

    /**
     * @return array{class: string, name: string, params: array{baseUrl: string, apiKey: string, modelName: string}}
     */
    public function jsonSerialize(): array
    {
        return [
            'class' => $this->class,
            'name' => $this->name,
            'params' => [
                'baseUrl' => $this->baseUrl,
                'apiKey' => $this->apiKey,
                'modelName' => $this->modelName,
            ],
        ];
    }
}
