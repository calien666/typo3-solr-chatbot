<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Middleware;

use Calien\SolrChatbot\Chat\AnswerSlotLimiter;
use Calien\SolrChatbot\Chat\ChatInputParser;
use Calien\SolrChatbot\Chat\ChatRateLimiter;
use Calien\SolrChatbot\Chat\ChatService;
use Calien\SolrChatbot\Chat\ChatSettingsFactory;
use Calien\SolrChatbot\Domain\ChatRequest;
use Calien\SolrChatbot\Domain\ChatSettings;
use Calien\SolrChatbot\Exception\InvalidChatInputException;
use Calien\SolrChatbot\Http\NdjsonStream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Answers `POST <language base>/_chatbot/ask` of every site with the chatbot enabled, as a stream of NDJSON events.
 * Registered after the frontend user authentication and before the page resolver.
 */
final readonly class ChatbotMiddleware implements MiddlewareInterface
{
    private const PATH = '/_chatbot/ask';

    /**
     * Seconds a client waits before asking again when every answer slot of the site is taken.
     */
    private const BUSY_RETRY_AFTER = 10;

    public function __construct(
        private ChatSettingsFactory $settingsFactory,
        private ChatRateLimiter $rateLimiter,
        private AnswerSlotLimiter $slotLimiter,
        private ChatInputParser $inputParser,
        private ChatService $chatService,
        private Context $context,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage
            || $request->getUri()->getPath() !== rtrim($language->getBase()->getPath(), '/') . self::PATH
        ) {
            return $handler->handle($request);
        }
        return $this->ask($request, $site, $language);
    }

    private function ask(ServerRequestInterface $request, Site $site, SiteLanguage $language): ResponseInterface
    {
        if (!$this->settingsFactory->isEnabled($site)) {
            return $this->error(404, 'not_found');
        }
        if ($request->getMethod() !== 'POST') {
            return $this->error(405, 'method_not_allowed')->withHeader('Allow', 'POST');
        }
        $settings = $this->settingsFactory->forSite($site, $language);
        $clientAddress = NormalizedParams::createFromRequest($request)->getRemoteAddress();
        $retryAfter = $this->rateLimiter->consume($site->getIdentifier(), $clientAddress, $settings->chat);
        if ($retryAfter !== null) {
            return $this->error(429, 'rate_limited')->withHeader('Retry-After', (string)$retryAfter);
        }
        return $this->answer((string)$request->getBody(), $site, $language, $settings);
    }

    private function answer(string $body, Site $site, SiteLanguage $language, ChatSettings $settings): ResponseInterface
    {
        try {
            $input = $this->inputParser->parse($body, $settings->chat->maximumQuestionLength, $settings->chat->maximumHistoryTurns);
        } catch (InvalidChatInputException) {
            return $this->error(400, 'invalid_request');
        }
        $userGroups = array_values(array_map('intval', (array)$this->context->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1])));
        $scope = $this->settingsFactory->scope($site, $language->getLanguageId(), $userGroups);
        if ($scope === null) {
            return $this->error(503, 'not_indexed');
        }
        $slot = $this->slotLimiter->acquire($site->getIdentifier(), $settings->chat);
        if ($slot === null) {
            return $this->error(503, 'busy')->withHeader('Retry-After', (string)self::BUSY_RETRY_AFTER);
        }
        $events = $this->chatService->answer(new ChatRequest($input->question, $input->history, $scope), $settings);
        return (new Response(new NdjsonStream($this->slotLimiter->guard($slot, $events))))
            ->withHeader('Content-Type', 'application/x-ndjson; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Accel-Buffering', 'no');
    }

    private function error(int $status, string $code): ResponseInterface
    {
        return (new JsonResponse(['error' => $code], $status))->withHeader('Cache-Control', 'no-store');
    }
}
