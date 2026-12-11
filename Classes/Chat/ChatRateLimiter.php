<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\ChatConfiguration;
use TYPO3\CMS\Core\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limits the chat requests of one client per site with a sliding window, stored in TYPO3's `ratelimiter` cache.
 */
final readonly class ChatRateLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $rateLimiterFactory,
    ) {}

    /**
     * @return int|null Seconds until the client may ask again, null when the request is accepted
     */
    public function consume(string $siteIdentifier, string $clientAddress, ChatConfiguration $configuration): ?int
    {
        $limit = $this->rateLimiterFactory->createLimiter([
            'id' => 'solr-chatbot-' . $siteIdentifier,
            'policy' => 'sliding_window',
            'limit' => $configuration->rateLimit,
            'interval' => $configuration->rateLimitInterval . ' seconds',
        ], $clientAddress)->consume();
        if ($limit->isAccepted()) {
            return null;
        }
        return max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
