<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * One message of a chat with the language model. The role is `system`, `user` or `assistant`; a visitor's history
 * only holds `user` and `assistant`.
 */
final readonly class ChatMessage
{
    public function __construct(
        public string $role,
        public string $content,
    ) {}
}
