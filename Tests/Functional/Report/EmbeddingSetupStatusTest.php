<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Report;

use Calien\SolrChatbot\Report\EmbeddingSetupStatus;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;

final class EmbeddingSetupStatusTest extends AbstractFunctionalTestCase
{
    use ChatbotSiteTrait;
    use WireMockTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->resetWireMock();
    }

    protected function tearDown(): void
    {
        $this->resetSolrCaches();
        parent::tearDown();
    }

    #[Test]
    public function workingSetupReportsOk(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('10.0.0', 768);
        $this->stubOllama(['embeddinggemma:latest', 'qwen3:4b-instruct-2507-q4_K_M'], 768);

        $statuses = $this->get(EmbeddingSetupStatus::class)->getStatus();

        $this->assertNotEmpty($statuses);
        foreach ($statuses as $status) {
            $this->assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity(), $status->getTitle() . ': ' . $status->getMessage());
        }
        $this->assertSame('10.0.0', $this->statusTitled($statuses, 'Solr version of core core_de')->getValue());
        $this->assertSame('768', $this->statusTitled($statuses, 'Vector dimension of core core_en')->getValue());
        $this->assertSame('qwen3:4b-instruct-2507-q4_K_M', $this->statusTitled($statuses, 'Chat model')->getValue());
    }

    #[Test]
    public function chatModelMissingInOllamaIsAnError(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('10.0.0', 768);
        $this->stubOllama(['embeddinggemma:latest', 'llama3:latest'], 768);

        $statuses = $this->get(EmbeddingSetupStatus::class)->getStatus();

        $status = $this->statusTitled($statuses, 'Chat model');
        $this->assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        $this->assertStringContainsString('qwen3', $status->getMessage());
        $this->assertSame(ContextualFeedbackSeverity::OK, $this->statusTitled($statuses, 'Embedding model')->getSeverity());
    }

    #[Test]
    public function chatModelWithTagMatchesExactly(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama', [
            'settings' => [
                'solrChatbot' => [
                    'ollama' => [
                        'url' => getenv('MOCK_BASE_URL') . '/ollama',
                        'embeddingModel' => 'embeddinggemma',
                    ],
                    'chat' => [
                        'model' => 'qwen3:0.6b',
                    ],
                ],
            ],
        ]);
        $this->stubSolr('10.0.0', 768);
        $this->stubOllama(['embeddinggemma:latest', 'qwen3:0.6b'], 768);

        $status = $this->statusTitled($this->get(EmbeddingSetupStatus::class)->getStatus(), 'Chat model');

        $this->assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity());
    }

    #[Test]
    public function unsupportedSolrVersionIsAnError(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('10.1.0', 768);
        $this->stubOllama(['embeddinggemma:latest'], 768);

        $status = $this->statusTitled($this->get(EmbeddingSetupStatus::class)->getStatus(), 'Solr version of core core_en');

        $this->assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        $this->assertStringContainsString('10.1.0', $status->getMessage());
    }

    #[Test]
    public function unreachableOllamaIsAnError(): void
    {
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeChatbotSite(sprintf('http://%s:1', $mock['host'] ?? ''));
        $this->stubSolr('10.0.0', 768);

        $status = $this->statusTitled($this->get(EmbeddingSetupStatus::class)->getStatus(), 'Ollama');

        $this->assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
    }

    #[Test]
    public function embeddingModelMissingInOllamaIsAnError(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('10.0.0', 768);
        $this->stubOllama(['qwen3:0.6b', 'nomic-embed-text:latest'], 768);

        $status = $this->statusTitled($this->get(EmbeddingSetupStatus::class)->getStatus(), 'Embedding model');

        $this->assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        $this->assertStringContainsString('embeddinggemma', $status->getMessage());
    }

    #[Test]
    public function dimensionMismatchIsAnError(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('10.0.0', 768);
        $this->stubOllama(['embeddinggemma:latest'], 384);

        $status = $this->statusTitled($this->get(EmbeddingSetupStatus::class)->getStatus(), 'Vector dimension of core core_en');

        $this->assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        $this->assertStringContainsString('384', $status->getMessage());
        $this->assertStringContainsString('768', $status->getMessage());
    }

    /**
     * @param array<Status> $statuses
     */
    private function statusTitled(array $statuses, string $title): Status
    {
        foreach ($statuses as $status) {
            if (str_ends_with($status->getTitle(), $title)) {
                return $status;
            }
        }
        $this->fail(sprintf('No status titled "%s".', $title));
    }

    private function stubSolr(string $version, int $dimension): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/admin/info/system',
        ], [
            'status' => 200,
            'jsonBody' => [
                'lucene' => [
                    'solr-spec-version' => $version,
                ],
            ],
        ]);
        $this->stub([
            'method' => 'GET',
            'urlPathPattern' => '/solr/core_[a-z]+/schema/fields/vector',
        ], [
            'status' => 200,
            'jsonBody' => [
                'field' => [
                    'name' => 'vector',
                    'type' => 'knn_vector',
                ],
            ],
        ]);
        $this->stub([
            'method' => 'GET',
            'urlPathPattern' => '/solr/core_[a-z]+/schema/fieldtypes/knn_vector',
        ], [
            'status' => 200,
            'jsonBody' => [
                'fieldType' => [
                    'name' => 'knn_vector',
                    'vectorDimension' => $dimension,
                ],
            ],
        ]);
    }

    /**
     * @param list<string> $models
     */
    private function stubOllama(array $models, int $dimension): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/ollama/api/tags',
        ], [
            'status' => 200,
            'jsonBody' => [
                'models' => array_map(static fn(string $name): array => ['name' => $name], $models),
            ],
        ]);
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/ollama/v1/embeddings',
            'bodyPatterns' => [
                [
                    'matchesJsonPath' => '$[?(@.model == \'embeddinggemma\')]',
                ],
            ],
        ], [
            'status' => 200,
            'jsonBody' => [
                'object' => 'list',
                'data' => [
                    [
                        'object' => 'embedding',
                        'index' => 0,
                        'embedding' => array_fill(0, $dimension, 0.01),
                    ],
                ],
            ],
        ]);
    }
}
