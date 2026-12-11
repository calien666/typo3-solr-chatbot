<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\ChatRequest;
use Calien\SolrChatbot\Domain\ChatSettings;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Domain\Source;
use Calien\SolrChatbot\Exception\ChatModelFailedException;
use Calien\SolrChatbot\Exception\RetrievalFailedException;
use Calien\SolrChatbot\Retrieval\RetrievalService;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Context\Context;

/**
 * Answers a visitor's question from the chunks of the site, as NDJSON lines ready to be streamed: a `status` event
 * `searching` before the chunks are retrieved and `writing` before the model is asked, `token` events while the model
 * writes, then `sources` with the sources the answer cites, the configured `notice` when it cites any, and
 * `done`. A failure ends the stream with an `error` and `done` event.
 * Neither the question nor the answer is stored or logged.
 */
#[Autoconfigure(public: true)]
final readonly class ChatService
{
    public function __construct(
        private RetrievalService $retrieval,
        private ChatClientInterface $chatClient,
        private PromptBuilder $promptBuilder,
        private CitationParser $citationParser,
        private QuestionAnalysisParser $analysisParser,
        private StreamEventEncoder $encoder,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return \Generator<int, string>
     */
    public function answer(ChatRequest $request, ChatSettings $settings): \Generator
    {
        yield $this->encoder->status('searching');
        try {
            $chunks = $this->retrieval->retrieve($this->retrievalQuestion($request, $settings), $request->scope, $settings->retrieval);
        } catch (RetrievalFailedException $exception) {
            $this->logger->error('Chunks could not be retrieved from Solr core {core}: {message}', [
                'core' => $request->scope->core->name,
                'message' => $exception->getMessage(),
            ]);
            yield $this->encoder->error('retrieval_failed');
            yield $this->encoder->done();
            return;
        }
        if ($chunks === []) {
            yield $this->encoder->token($settings->chat->noAnswerText);
            yield $this->encoder->sources([]);
            yield $this->encoder->done();
            return;
        }
        yield from $this->streamAnswer($request, $settings, $chunks);
    }

    /**
     * @param list<ScoredChunk> $chunks
     * @return \Generator<int, string>
     */
    private function streamAnswer(ChatRequest $request, ChatSettings $settings, array $chunks): \Generator
    {
        $messages = $this->promptBuilder->answerMessages(
            $request->question,
            $chunks,
            $request->history,
            $settings->chat,
            $this->today($settings->chat->timezone),
        );
        yield $this->encoder->status('writing');
        $answer = '';
        try {
            foreach ($this->chatClient->stream($settings->server, $settings->chat, $messages) as $token) {
                $answer .= $token;
                yield $this->encoder->token($token);
            }
        } catch (ChatModelFailedException $exception) {
            $this->logger->error('Chat model {model} did not finish its answer: {message}', [
                'model' => $settings->chat->model,
                'message' => $exception->getMessage(),
            ]);
            yield $this->encoder->error('chat_model_failed');
            yield $this->encoder->done();
            return;
        }
        $sources = $this->citedSources($answer, $chunks, $settings->chat->noAnswerText);
        yield $this->encoder->sources($sources);
        if ($sources !== [] && $settings->chat->noticeText !== '') {
            yield $this->encoder->notice($settings->chat->noticeText);
        }
        yield $this->encoder->done();
    }

    /**
     * @param list<ScoredChunk> $chunks
     * @return list<Source> The sources the answer cites, with the numbers of the prompt; none for a refusal
     */
    private function citedSources(string $answer, array $chunks, string $noAnswerText): array
    {
        if ($this->citationParser->isRefusal($answer, $noAnswerText)) {
            return [];
        }
        $sources = [];
        foreach ($this->citationParser->citedNumbers($answer, count($chunks)) as $number) {
            $scored = $chunks[$number - 1];
            $sources[] = new Source($number, $this->promptBuilder->title($scored), $scored->chunk->url);
        }
        return $sources;
    }

    /**
     * The date of the context, in the time zone of the site or the PHP default time zone
     */
    private function today(string $timezone): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        $now = $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
        return $now->setTimezone(new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get()));
    }

    /**
     * Resolves a follow-up into a standalone question; the first question of a conversation is used as it is.
     */
    private function retrievalQuestion(ChatRequest $request, ChatSettings $settings): string
    {
        if ($request->history === []) {
            return $request->question;
        }
        $messages = $this->promptBuilder->standaloneQuestionMessages($request->question, $request->history);
        try {
            $output = $this->chatClient->complete($settings->server, $settings->chat, $messages, $this->analysisParser->schema());
        } catch (ChatModelFailedException $exception) {
            $this->logger->warning('Chat model {model} could not analyse a follow-up question: {message}', [
                'model' => $settings->chat->model,
                'message' => $exception->getMessage(),
            ]);
            return $request->question;
        }
        $analysis = $this->analysisParser->parse($output, $request->question);
        if (!$analysis->matchedSchema) {
            $this->logger->notice('Chat model {model} answered the analysis of a follow-up question without the expected JSON.', [
                'model' => $settings->chat->model,
            ]);
        }
        return $analysis->question;
    }
}
