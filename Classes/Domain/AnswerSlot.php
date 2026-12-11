<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * The place of one answer in the concurrency limit of a site, as AnswerSlotLimiter hands it out. An empty id stands
 * for a site without limit, which keeps no slots.
 */
final readonly class AnswerSlot
{
    public function __construct(
        public string $siteIdentifier,
        public string $id,
    ) {}
}
