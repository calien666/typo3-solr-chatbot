<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How the chatbot addresses visitors in languages that distinguish it, e.g. "Sie" or "du" in German.
 */
enum AddressForm: string
{
    case Formal = 'formal';
    case Informal = 'informal';
}
