<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Chat;

use Calien\SolrChatbot\Chat\AnswerSlotLimiter;
use Calien\SolrChatbot\Domain\ChatConfiguration;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;

final class AnswerSlotLimiterTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function noSlotIsLeftWhenTheLimitIsReached(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);

        $first = $limiter->acquire('main', $this->configuration(2));
        $second = $limiter->acquire('main', $this->configuration(2));
        $third = $limiter->acquire('main', $this->configuration(2));

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertNotSame($first->id, $second->id);
        $this->assertNull($third);
    }

    #[Test]
    public function releasedSlotIsFreeAgain(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);
        $slot = $limiter->acquire('main', $this->configuration(1));
        $this->assertNotNull($slot);

        $limiter->release($slot);

        $this->assertNotNull($limiter->acquire('main', $this->configuration(1)));
    }

    #[Test]
    public function slotsAreCountedPerSite(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);

        $this->assertNotNull($limiter->acquire('main', $this->configuration(1)));
        $this->assertNotNull($limiter->acquire('other', $this->configuration(1)));
        $this->assertNull($limiter->acquire('main', $this->configuration(1)));
    }

    #[Test]
    public function zeroMeansNoLimit(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);

        for ($i = 0; $i < 20; $i++) {
            $this->assertNotNull($limiter->acquire('main', $this->configuration(0)));
        }
    }

    #[Test]
    public function slotExpiresAfterTheMaximumAnswerTime(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);
        $this->assertNotNull($limiter->acquire('main', $this->configuration(1, 1)));

        sleep(2);

        $this->assertNotNull($limiter->acquire('main', $this->configuration(1, 1)));
    }

    #[Test]
    public function guardedStreamReleasesItsSlotWhenItEnds(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);
        $slot = $limiter->acquire('main', $this->configuration(1));
        $this->assertNotNull($slot);

        $lines = iterator_to_array($limiter->guard($slot, $this->stream(['a', 'b'])), false);

        $this->assertSame(['a', 'b'], $lines);
        $this->assertNotNull($limiter->acquire('main', $this->configuration(1)));
    }

    #[Test]
    public function guardedStreamReleasesItsSlotWhenItFails(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);
        $slot = $limiter->acquire('main', $this->configuration(1));
        $this->assertNotNull($slot);

        try {
            foreach ($limiter->guard($slot, $this->failingStream()) as $line) {
                $this->assertSame('a', $line);
            }
            $this->fail('The stream did not fail.');
        } catch (\LogicException) {
        }

        $this->assertNotNull($limiter->acquire('main', $this->configuration(1)));
    }

    #[Test]
    public function guardedStreamReleasesItsSlotWhenItIsCancelled(): void
    {
        $limiter = $this->get(AnswerSlotLimiter::class);
        $slot = $limiter->acquire('main', $this->configuration(1));
        $this->assertNotNull($slot);
        $stream = $limiter->guard($slot, $this->stream(['a', 'b']));
        $this->assertSame('a', $stream->current());

        unset($stream);

        $this->assertNotNull($limiter->acquire('main', $this->configuration(1)));
    }

    private function configuration(int $maximumConcurrentAnswers, int $maximumAnswerTime = 120): ChatConfiguration
    {
        return new ChatConfiguration('qwen3', '', '', 500, 6, 10, 10, 60, '', $maximumConcurrentAnswers, $maximumAnswerTime);
    }

    /**
     * @param list<string> $lines
     * @return \Generator<int, string>
     */
    private function stream(array $lines): \Generator
    {
        yield from $lines;
    }

    /**
     * @return \Generator<int, string>
     */
    private function failingStream(): \Generator
    {
        yield 'a';
        throw new \LogicException('The answer broke.', 1796979433);
    }
}
