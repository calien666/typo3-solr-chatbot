<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * Result of one embedding setup check, shown in the reports module.
 */
final readonly class SetupCheck
{
    public function __construct(
        public string $title,
        public string $value,
        public bool $passed,
        public string $message = '',
    ) {}
}
