<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How one site answers questions: chat model, prompt, form of address, input limits, rate and concurrency limits and
 * the notice sent with answers. 0 concurrent answers means no limit.
 * Build it with ChatConfigurationFactory from the site settings. An empty no-answer text means the translated default;
 * the notice text may be an `LLL:` reference until ChatSettingsFactory resolves it, and empty means no notice.
 */
final readonly class ChatConfiguration
{
    /**
     * @param float|null $temperature The `temperature` option of the chat model, null for the default of the model
     * @param int $contextLength The `num_ctx` option of the chat model, 0 for the default of the model
     * @param string $timezone The time zone of today's date in the prompt, empty for the PHP default time zone
     */
    public function __construct(
        public string $model,
        public string $systemPrompt,
        public string $noAnswerText,
        public int $maximumQuestionLength,
        public int $maximumHistoryTurns,
        public int $timeout,
        public int $rateLimit,
        public int $rateLimitInterval,
        public string $noticeText,
        public int $maximumConcurrentAnswers,
        public int $maximumAnswerTime,
        public ?float $temperature = null,
        public int $contextLength = 0,
        public string $timezone = '',
        public AddressForm $addressForm = AddressForm::Formal,
    ) {}
}
