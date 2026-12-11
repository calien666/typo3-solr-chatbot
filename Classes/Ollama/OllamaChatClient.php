<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Ollama;

use Calien\SolrChatbot\Chat\ChatClientInterface;
use Calien\SolrChatbot\Domain\ChatbotConfiguration;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Domain\ChatMessage;
use Calien\SolrChatbot\Exception\ChatModelFailedException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Chat with a model of Ollama through its native `/api/chat` endpoint, with thinking switched off and the model
 * options of the site.
 */
#[AsAlias(ChatClientInterface::class)]
#[Autoconfigure(public: true)]
final readonly class OllamaChatClient implements ChatClientInterface
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    public function stream(ChatbotConfiguration $server, ChatConfiguration $chat, array $messages): \Generator
    {
        $body = $this->send($server, $chat, $messages, true)->getBody();
        $buffer = '';
        try {
            while (!$body->eof()) {
                $buffer .= $body->read(8192);
                while (($end = strpos($buffer, "\n")) !== false) {
                    $line = $this->decodeLine(substr($buffer, 0, $end), $chat);
                    $buffer = substr($buffer, $end + 1);
                    if ($line['done'] ?? false) {
                        return;
                    }
                    yield $this->content($line);
                }
            }
        } catch (\RuntimeException $exception) {
            if ($exception instanceof ChatModelFailedException) {
                throw $exception;
            }
            throw new ChatModelFailedException(sprintf('The answer of chat model %s broke off: %s', $chat->model, $exception->getMessage()), 1796944800, $exception);
        }
        if (trim($buffer) !== '' && ($this->decodeLine($buffer, $chat)['done'] ?? false)) {
            return;
        }
        throw new ChatModelFailedException(sprintf('The answer of chat model %s ended before it was done.', $chat->model), 1796944695);
    }

    public function complete(ChatbotConfiguration $server, ChatConfiguration $chat, array $messages, array $format = []): string
    {
        $response = $this->send($server, $chat, $messages, false, $format);
        return trim($this->content($this->decodeLine((string)$response->getBody(), $chat)));
    }

    /**
     * @param list<ChatMessage> $messages
     * @param array<string, mixed> $format
     */
    private function send(ChatbotConfiguration $server, ChatConfiguration $chat, array $messages, bool $stream, array $format = []): ResponseInterface
    {
        $body = [
            'model' => $chat->model,
            'messages' => array_map(static fn(ChatMessage $message): array => [
                'role' => $message->role,
                'content' => $message->content,
            ], $messages),
            'stream' => $stream,
            'think' => false,
        ];
        if ($format !== []) {
            $body['format'] = $format;
        }
        $options = $this->options($chat);
        if ($options !== []) {
            $body['options'] = $options;
        }
        try {
            $response = $this->requestFactory->request(rtrim($server->ollamaUrl, '/') . '/api/chat', 'POST', [
                'http_errors' => false,
                'stream' => $stream,
                'timeout' => $chat->timeout,
                'json' => $body,
            ]);
        } catch (ClientExceptionInterface $exception) {
            throw new ChatModelFailedException(sprintf('Ollama did not answer for chat model %s: %s', $chat->model, $exception->getMessage()), 1796944693, $exception);
        }
        if ($response->getStatusCode() !== 200) {
            throw new ChatModelFailedException(sprintf('Ollama refused chat model %s with HTTP %d.', $chat->model, $response->getStatusCode()), 1796944694);
        }
        return $response;
    }

    /**
     * @return array<string, int|float> The configured model options; the defaults of the model apply to the others
     */
    private function options(ChatConfiguration $chat): array
    {
        $options = [];
        if ($chat->temperature !== null) {
            $options['temperature'] = $chat->temperature;
        }
        if ($chat->contextLength > 0) {
            $options['num_ctx'] = $chat->contextLength;
        }
        return $options;
    }

    /**
     * @return array<mixed>
     */
    private function decodeLine(string $line, ChatConfiguration $chat): array
    {
        $decoded = json_decode($line, true);
        if (!is_array($decoded) || isset($decoded['error'])) {
            $reason = is_array($decoded) && is_string($decoded['error']) ? $decoded['error'] : 'no JSON';
            throw new ChatModelFailedException(sprintf('Chat model %s failed: %s', $chat->model, $reason), 1796944696);
        }
        return $decoded;
    }

    /**
     * @param array<mixed> $line
     */
    private function content(array $line): string
    {
        $content = is_array($line['message'] ?? null) ? ($line['message']['content'] ?? '') : '';
        return is_string($content) ? $content : '';
    }
}
