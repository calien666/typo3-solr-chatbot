<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Command;

use Calien\SolrChatbot\Command\UploadModelCommand;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class UploadModelCommandTest extends AbstractFunctionalTestCase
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
    public function uploadsTheModelToTheCoresOfAllLanguages(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubModelStore('core_en', []);
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $expectedDefinition = [
            'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
            'name' => 'language-models',
            'params' => [
                'baseUrl' => 'http://ollama:11434/v1',
                'apiKey' => 'ollama',
                'modelName' => 'embeddinggemma',
            ],
        ];
        foreach (['core_en', 'core_de'] as $core) {
            $uploads = $this->findRequests('PUT', '/solr/' . $core . '/schema/text-to-vector-model-store');
            $this->assertCount(1, $uploads, $core);
            $this->assertSame($expectedDefinition, json_decode($uploads[0]['body'], true), $core);
            $this->assertCount(1, $this->findRequests('GET', '/solr/admin/cores?action=RELOAD&core=' . $core), $core);
        }
        $this->assertSame([], $this->findRequests('DELETE', '/solr/core_en/schema/text-to-vector-model-store/language-models'));
    }

    #[Test]
    public function existingModelIsReplaced(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubModelStore('core_en', [
            [
                'name' => 'language-models',
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'params' => [
                    'baseUrl' => 'http://ollama:11434/v1',
                    'modelName' => 'nomic-embed-text',
                ],
            ],
        ]);
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $deletes = $this->findRequests('DELETE', '/solr/core_en/schema/text-to-vector-model-store/language-models');
        $this->assertCount(1, $deletes);
        $uploads = $this->findRequests('PUT', '/solr/core_en/schema/text-to-vector-model-store');
        $this->assertCount(1, $uploads);
        $this->assertGreaterThan($deletes[0]['loggedDate'], $uploads[0]['loggedDate']);
        $this->assertStringContainsString('full reindex', $commandTester->getDisplay());
    }

    #[Test]
    public function missingModelStoreFailsNamingTheCore(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubModelStore('core_en', []);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_de/schema/text-to-vector-model-store',
        ], [
            'status' => 404,
        ]);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('core_de', $commandTester->getDisplay());
        $this->assertSame([], $this->findRequests('PUT', '/solr/core_de/schema/text-to-vector-model-store'));
    }

    #[Test]
    public function unreachableCoreFailsAndTheRemainingCoresAreUploaded(): void
    {
        $this->writeChatbotSite('http://ollama:11434', [], [
            0 => [
                'solr_port_read' => 1,
            ],
        ]);
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('core_en', $commandTester->getDisplay());
        $this->assertCount(1, $this->findRequests('PUT', '/solr/core_de/schema/text-to-vector-model-store'));
    }

    #[Test]
    public function refusedUploadAfterRemovingTheOldModelSaysTheCoreHasNoModel(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubExistingModel('core_en');
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $this->stub([
            'method' => 'PUT',
            'urlPath' => '/solr/core_en/schema/text-to-vector-model-store',
        ], [
            'status' => 500,
        ]);
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $display = (string)preg_replace('/\s+/', ' ', $commandTester->getDisplay());
        $this->assertStringContainsString('Solr core core_en has no model now', $display);
        $this->assertStringContainsString('upload again', $display);
        $this->assertCount(1, $this->findRequests('PUT', '/solr/core_de/schema/text-to-vector-model-store'));
    }

    #[Test]
    public function unreachableCoreAfterRemovingTheOldModelSaysTheCoreHasNoModel(): void
    {
        $this->writeChatbotSite('http://ollama:11434');
        $this->stubExistingModel('core_en');
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $this->stub([
            'method' => 'PUT',
            'urlPath' => '/solr/core_en/schema/text-to-vector-model-store',
        ], [
            'fault' => 'CONNECTION_RESET_BY_PEER',
        ]);
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $display = (string)preg_replace('/\s+/', ' ', $commandTester->getDisplay());
        $this->assertStringContainsString('Solr core core_en has no model now', $display);
        $this->assertStringContainsString('upload again', $display);
    }

    private function stubExistingModel(string $core): void
    {
        $this->stubModelStore($core, [
            [
                'name' => 'language-models',
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'params' => [
                    'baseUrl' => 'http://ollama:11434/v1',
                    'modelName' => 'nomic-embed-text',
                ],
            ],
        ]);
    }

    /**
     * @param list<array<string, mixed>> $models
     */
    private function stubModelStore(string $core, array $models): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/schema/text-to-vector-model-store',
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
                'models' => $models,
            ],
        ]);
    }

    private function stubUploadAndReload(): void
    {
        $this->stub([
            'method' => 'DELETE',
            'urlPathPattern' => '/solr/[a-z_]+/schema/text-to-vector-model-store/language-models',
        ], [
            'status' => 200,
        ]);
        $this->stub([
            'method' => 'PUT',
            'urlPathPattern' => '/solr/[a-z_]+/schema/text-to-vector-model-store',
            'headers' => [
                'Content-Type' => [
                    'contains' => 'application/json',
                ],
            ],
        ], [
            'status' => 200,
        ]);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/admin/cores',
            'queryParameters' => [
                'action' => [
                    'equalTo' => 'RELOAD',
                ],
            ],
        ], [
            'status' => 200,
        ]);
    }
}
