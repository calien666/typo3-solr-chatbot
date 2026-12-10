<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Report;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\SetupCheck;
use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Ollama\OllamaClient;
use Calien\SolrChatbot\Solr\SolrInfoClient;

/**
 * Checks whether Solr and Ollama can create vectors for a site: Solr 10.0.x, Ollama reachable, embedding model
 * installed, embedding dimension equal to the dimension of the vector field.
 */
final readonly class EmbeddingSetupChecker
{
    public function __construct(
        private SolrInfoClient $solrInfoClient,
        private OllamaClient $ollamaClient,
    ) {}

    /**
     * @param list<SolrCore> $cores
     * @return list<SetupCheck>
     */
    public function check(ChatbotConfiguration $configuration, array $cores): array
    {
        $checks = [];
        foreach ($cores as $core) {
            $checks[] = $this->checkSolrVersion($core);
        }
        $modelNames = $this->ollamaClient->modelNames($configuration);
        if ($modelNames === null) {
            $checks[] = new SetupCheck('Ollama', $configuration->ollamaUrl, false, sprintf('Ollama does not answer at %s.', $configuration->ollamaUrl));
            return $checks;
        }
        $checks[] = new SetupCheck('Ollama', $configuration->ollamaUrl, true);
        if (!in_array($configuration->embeddingModel, $modelNames, true) && !in_array($configuration->embeddingModel . ':latest', $modelNames, true)) {
            $checks[] = new SetupCheck('Embedding model', $configuration->embeddingModel, false, sprintf('Ollama has no model %s. Pull it with "ollama pull %s".', $configuration->embeddingModel, $configuration->embeddingModel));
            return $checks;
        }
        $checks[] = new SetupCheck('Embedding model', $configuration->embeddingModel, true);
        $embeddingDimension = $this->ollamaClient->embeddingDimension($configuration);
        foreach ($cores as $core) {
            $checks[] = $this->checkDimension($core, $embeddingDimension);
        }
        return $checks;
    }

    private function checkSolrVersion(SolrCore $core): SetupCheck
    {
        $title = sprintf('Solr version of core %s', $core->name);
        $version = $this->solrInfoClient->version($core);
        if ($version === null) {
            return new SetupCheck($title, 'unknown', false, sprintf('Solr does not answer at %s.', $core->solrUri));
        }
        if (!str_starts_with($version, '10.0.')) {
            return new SetupCheck($title, $version, false, sprintf('Solr %s is not supported; the chatbot needs Solr 10.0.x.', $version));
        }
        return new SetupCheck($title, $version, true);
    }

    private function checkDimension(SolrCore $core, ?int $embeddingDimension): SetupCheck
    {
        $title = sprintf('Vector dimension of core %s', $core->name);
        $fieldDimension = $this->solrInfoClient->vectorDimension($core);
        if ($embeddingDimension === null || $fieldDimension === null) {
            return new SetupCheck($title, 'unknown', false, 'The dimension of the embeddings or of the vector field could not be read.');
        }
        if ($embeddingDimension !== $fieldDimension) {
            return new SetupCheck($title, (string)$fieldDimension, false, sprintf('The embedding model returns %d dimensions, the vector field has %d. Set solr.vector.dimension to %d and recreate the core, or choose another model.', $embeddingDimension, $fieldDimension, $embeddingDimension));
        }
        return new SetupCheck($title, (string)$fieldDimension, true);
    }
}
