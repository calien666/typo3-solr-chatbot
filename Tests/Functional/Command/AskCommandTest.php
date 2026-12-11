<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Command;

use Calien\SolrChatbot\Command\AskCommand;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\ChatbotSiteTrait;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class AskCommandTest extends AbstractFunctionalTestCase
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
    public function printsTheAnswerAndItsSourcesAsAnAnonymousVisitor(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('core_de');
        $this->stubChat(json_encode(['message' => ['role' => 'assistant', 'content' => 'Drei Monate '], 'done' => false]) . "\n"
            . json_encode(['message' => ['role' => 'assistant', 'content' => '[1].'], 'done' => false]) . "\n"
            . json_encode(['done' => true]) . "\n");
        $commandTester = new CommandTester($this->get(AskCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
            'language' => '1',
            'question' => 'Wie lang ist die Kündigungsfrist?',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Drei Monate [1].', $display);
        $this->assertStringContainsString('[1] Verträge: http://localhost/de/vertraege#c11', $display);
        $this->assertStringContainsString('Verbindlich sind die verlinkten Seiten.', $display);
        $requests = $this->findRequests('GET', '/solr/core_de/select', 'urlPath');
        $this->assertNotSame([], $requests);
        foreach ($requests as $request) {
            $this->assertStringContainsString('fq=' . rawurlencode('{!typo3access}0,-1'), $request['url']);
        }
    }

    #[Test]
    public function verboseOutputListsTheRetrievedChunksBeforeTheAnswer(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('core_de');
        $this->stubChat(json_encode(['message' => ['role' => 'assistant', 'content' => 'Drei Monate [1].'], 'done' => false]) . "\n"
            . json_encode(['done' => true]) . "\n");
        $commandTester = new CommandTester($this->get(AskCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
            'language' => '1',
            'question' => 'Wie lang ist die Kündigungsfrist?',
        ], [
            'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $display = $commandTester->getDisplay();
        $this->assertMatchesRegularExpression('/Rank\s*\|\s*Lexical\s*\|\s*Vector\s*\|\s*Score\s*\|\s*Date\s*\|\s*Title\s*\|\s*URL/', $display);
        $this->assertMatchesRegularExpression('/\|\s*1\s*\|\s*1\s*\|\s*1\s*\|\s*0\.[0-9]{4}\s*\|\s*2026-03-01\s*\|\s*Verträge\s*\|\s*http:\/\/localhost\/de\/vertraege#c11\s*\|/u', $display);
        $this->assertLessThan(strpos($display, 'Drei Monate [1].'), strpos($display, 'Lexical'));
    }

    #[Test]
    public function normalOutputHasNoRetrievalDiagnostics(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('core_de');
        $this->stubChat(json_encode(['message' => ['role' => 'assistant', 'content' => 'Drei Monate [1].'], 'done' => false]) . "\n"
            . json_encode(['done' => true]) . "\n");
        $commandTester = new CommandTester($this->get(AskCommand::class));

        $commandTester->execute([
            'site' => 'chatbot',
            'language' => '1',
            'question' => 'Wie lang ist die Kündigungsfrist?',
        ]);

        $this->assertStringNotContainsString('Lexical', $commandTester->getDisplay());
    }

    #[Test]
    public function failingChatModelFailsTheCommand(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama');
        $this->stubSolr('core_en');
        $this->stubChat(json_encode(['error' => 'model not found']) . "\n");
        $commandTester = new CommandTester($this->get(AskCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
            'language' => '0',
            'question' => 'How long is the notice period?',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('chat_model_failed', $commandTester->getDisplay());
    }

    #[Test]
    public function languageWithoutSolrCoreFailsTheCommand(): void
    {
        $this->writeChatbotSite(getenv('MOCK_BASE_URL') . '/ollama', [], [
            1 => [
                'solr_enabled_read' => false,
            ],
        ]);
        $commandTester = new CommandTester($this->get(AskCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
            'language' => '1',
            'question' => 'Hallo?',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame([], $this->findRequests('POST', '/ollama/api/chat'));
    }

    private function stubSolr(string $core): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/select',
        ], [
            'status' => 200,
            'jsonBody' => [
                'response' => [
                    'numFound' => 1,
                    'docs' => [
                        [
                            'id' => 'a',
                            'uid' => 2,
                            'chunkAnchor_stringS' => 'c11',
                            'title' => 'Verträge',
                            'pageTitle_stringS' => 'Verträge',
                            'url' => 'http://localhost/de/vertraege#c11',
                            'content' => 'Die Kündigungsfrist beträgt drei Monate.',
                            'type' => 'pages',
                            'chunkDate_dateS' => '2026-03-01T09:15:00Z',
                        ],
                    ],
                ],
            ],
        ]);
    }

    private function stubChat(string $body): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/ollama/api/chat',
        ], [
            'status' => 200,
            'body' => $body,
        ]);
    }
}
