<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Chat;

use Calien\SolrChatbot\Domain\AnswerSlot;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Locking\LockFactory;

/**
 * Limits the answers a site generates at the same time. Take a slot with acquire() before any Solr or Ollama request
 * and wrap the answer stream with guard(), which releases the slot however the stream ends. A slot that is never
 * released expires after the maximum answer time of the site.
 *
 * The slots of a site are a list of expiry times in the cache `solr_chatbot_answer_slots`, changed under an exclusive
 * TYPO3 lock. Locks are local to one web server, so with several web servers the limit is not exact.
 */
#[Autoconfigure(public: true)]
final readonly class AnswerSlotLimiter
{
    public function __construct(
        private LockFactory $lockFactory,
        #[Autowire(service: 'cache.solr_chatbot_answer_slots')]
        private FrontendInterface $cache,
    ) {}

    /**
     * @return AnswerSlot|null null when every slot of the site is taken
     */
    public function acquire(string $siteIdentifier, ChatConfiguration $configuration): ?AnswerSlot
    {
        if ($configuration->maximumConcurrentAnswers === 0) {
            return new AnswerSlot($siteIdentifier, '');
        }
        $now = time();
        $id = bin2hex(random_bytes(8));
        $taken = $this->change($siteIdentifier, $configuration->maximumAnswerTime, static function (array $slots) use ($now, $id, $configuration): array {
            $slots = array_filter($slots, static fn(int $expires): bool => $expires > $now);
            if (count($slots) >= $configuration->maximumConcurrentAnswers) {
                return $slots;
            }
            $slots[$id] = $now + $configuration->maximumAnswerTime;
            return $slots;
        });
        return isset($taken[$id]) ? new AnswerSlot($siteIdentifier, $id) : null;
    }

    public function release(AnswerSlot $slot): void
    {
        if ($slot->id === '') {
            return;
        }
        $this->change($slot->siteIdentifier, null, static function (array $slots) use ($slot): array {
            unset($slots[$slot->id]);
            return $slots;
        });
    }

    /**
     * @param \Generator<int, string> $events
     * @return \Generator<int, string>
     */
    public function guard(AnswerSlot $slot, \Generator $events): \Generator
    {
        try {
            yield from $events;
        } finally {
            $this->release($slot);
        }
    }

    /**
     * @param \Closure(array<string, int>): array<string, int> $change
     * @param int|null $lifetime Seconds the list is kept; null keeps the time of the longest-running slot
     * @return array<string, int> The slots after the change, by id with their expiry time
     */
    private function change(string $siteIdentifier, ?int $lifetime, \Closure $change): array
    {
        $entry = 'slots_' . md5($siteIdentifier);
        $lock = $this->lockFactory->createLocker('solr_chatbot_answer_slots_' . md5($siteIdentifier));
        $lock->acquire();
        try {
            $stored = $this->cache->get($entry);
            $slots = $change(is_array($stored) ? array_map('intval', $stored) : []);
            $remaining = $slots === [] ? 0 : max($slots) - time();
            if ($remaining <= 0) {
                $this->cache->remove($entry);
                return $slots;
            }
            $this->cache->set($entry, $slots, [], max($lifetime ?? 0, $remaining));
            return $slots;
        } finally {
            $lock->release();
        }
    }
}
