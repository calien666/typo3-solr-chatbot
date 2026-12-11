<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Ollama;

use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Domain\ChatMessage;
use Calien\SolrChatbot\Exception\ChatModelFailedException;
use Calien\SolrChatbot\Ollama\OllamaChatClient;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use Calien\SolrChatbot\Tests\Functional\WireMockTrait;
use PHPUnit\Framework\Attributes\Test;

final class OllamaChatClientTest extends AbstractFunctionalTestCase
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
    public function streamedAnswerYieldsTheTokensInOrder(): void
    {
        $this->stubChat(200, self::lines([
            self::token('Three '),
            self::token('months [1].'),
            ['done' => true],
        ]));

        $tokens = iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()), false);

        $this->assertSame(['Three ', 'months [1].'], $tokens);
    }

    #[Test]
    public function streamedRequestCarriesModelMessagesAndNoThinking(): void
    {
        $this->stubChat(200, self::lines([['done' => true]]));

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()));

        $requests = $this->findRequests('POST', '/ollama/api/chat');
        $this->assertCount(1, $requests);
        $this->assertSame([
            'model' => 'qwen3',
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Rules',
                ],
                [
                    'role' => 'user',
                    'content' => 'Question?',
                ],
            ],
            'stream' => true,
            'think' => false,
        ], json_decode($requests[0]['body'], true));
    }

    #[Test]
    public function configuredModelOptionsAreSent(): void
    {
        $this->stubChat(200, self::lines([['done' => true]]));
        $chat = new ChatConfiguration('qwen3', '', '', 500, 6, 10, 10, 60, '', 4, 120, temperature: 0.2, contextLength: 8192);

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $chat, $this->messages()));

        $body = json_decode($this->findRequests('POST', '/ollama/api/chat')[0]['body'], true);
        $this->assertIsArray($body);
        $this->assertSame([
            'temperature' => 0.2,
            'num_ctx' => 8192,
        ], $body['options'] ?? null);
    }

    #[Test]
    public function completeSendsOnlyTheConfiguredOption(): void
    {
        $this->stubChat(200, json_encode(['message' => ['role' => 'assistant', 'content' => 'Answer'], 'done' => true]) . "\n");
        $chat = new ChatConfiguration('qwen3', '', '', 500, 6, 10, 10, 60, '', 4, 120, temperature: 0.0);

        $this->get(OllamaChatClient::class)->complete($this->ollama(), $chat, $this->messages());

        $body = json_decode($this->findRequests('POST', '/ollama/api/chat')[0]['body'], true);
        $this->assertIsArray($body);
        $this->assertEquals([
            'temperature' => 0,
        ], $body['options'] ?? null);
    }

    #[Test]
    public function completeReturnsTheWholeAnswer(): void
    {
        $this->stubChat(200, (string)json_encode([
            'message' => [
                'role' => 'assistant',
                'content' => " How much does the contract cost?\n",
            ],
            'done' => true,
        ]));

        $answer = $this->get(OllamaChatClient::class)->complete($this->ollama(), $this->chat(), $this->messages());

        $this->assertSame('How much does the contract cost?', $answer);
        $this->assertFalse(json_decode($this->findRequests('POST', '/ollama/api/chat')[0]['body'], true)['stream']);
    }

    #[Test]
    public function completeSendsTheJsonSchemaAsFormat(): void
    {
        $this->stubChat(200, (string)json_encode([
            'message' => [
                'role' => 'assistant',
                'content' => '{"question":"How much?","route":"content"}',
            ],
            'done' => true,
        ]));
        $schema = [
            'type' => 'object',
            'required' => [
                'question',
            ],
        ];

        $answer = $this->get(OllamaChatClient::class)->complete($this->ollama(), $this->chat(), $this->messages(), $schema);

        $this->assertSame('{"question":"How much?","route":"content"}', $answer);
        $this->assertSame($schema, json_decode($this->findRequests('POST', '/ollama/api/chat')[0]['body'], true)['format']);
    }

    #[Test]
    public function streamEndingWithoutDoneFailsAfterTheTokensReceived(): void
    {
        $this->stubChat(200, self::lines([
            self::token('Three '),
            self::token('months'),
        ]));
        $tokens = [];
        $failure = null;

        try {
            foreach ($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()) as $token) {
                $tokens[] = $token;
            }
        } catch (ChatModelFailedException $exception) {
            $failure = $exception;
        }

        $this->assertSame(['Three ', 'months'], $tokens);
        $this->assertInstanceOf(ChatModelFailedException::class, $failure);
        $this->assertSame(1796944695, $failure->getCode());
    }

    #[Test]
    public function errorLineInTheStreamFailsTheStream(): void
    {
        $this->stubChat(200, self::lines([
            self::token('Three '),
            ['error' => 'model runner has unexpectedly stopped'],
        ]));

        $this->expectException(ChatModelFailedException::class);
        $this->expectExceptionCode(1796944696);

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()));
    }

    #[Test]
    public function unknownModelFails(): void
    {
        $this->stubChat(404, '{"error":"model \"qwen3\" not found, try pulling it first"}');

        $this->expectException(ChatModelFailedException::class);
        $this->expectExceptionCode(1796944694);

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()));
    }

    #[Test]
    public function brokenConnectionFails(): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/ollama/api/chat',
        ], [
            'fault' => 'CONNECTION_RESET_BY_PEER',
        ]);

        $this->expectException(ChatModelFailedException::class);
        $this->expectExceptionCode(1796944693);

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(), $this->messages()));
    }

    #[Test]
    public function slowModelFailsAfterTheTimeout(): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/ollama/api/chat',
        ], [
            'status' => 200,
            'body' => self::lines([['done' => true]]),
            'fixedDelayMilliseconds' => 3000,
        ]);

        $this->expectException(ChatModelFailedException::class);
        $this->expectExceptionCode(1796944693);

        iterator_to_array($this->get(OllamaChatClient::class)->stream($this->ollama(), $this->chat(timeout: 1), $this->messages()));
    }

    private function ollama(): ChatbotConfiguration
    {
        return new ChatbotConfiguration(getenv('MOCK_BASE_URL') . '/ollama', 'embeddinggemma');
    }

    private function chat(int $timeout = 10): ChatConfiguration
    {
        return new ChatConfiguration('qwen3', '', '', 500, 6, $timeout, 10, 60, '', 4, 120);
    }

    /**
     * @return list<ChatMessage>
     */
    private function messages(): array
    {
        return [
            new ChatMessage('system', 'Rules'),
            new ChatMessage('user', 'Question?'),
        ];
    }

    private function stubChat(int $status, string $body): void
    {
        $this->stub([
            'method' => 'POST',
            'urlPath' => '/ollama/api/chat',
        ], [
            'status' => $status,
            'headers' => [
                'Content-Type' => 'application/x-ndjson',
            ],
            'body' => $body,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function token(string $text): array
    {
        return [
            'message' => [
                'role' => 'assistant',
                'content' => $text,
            ],
            'done' => false,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private static function lines(array $lines): string
    {
        return implode('', array_map(static fn(array $line): string => json_encode($line) . "\n", $lines));
    }
}
