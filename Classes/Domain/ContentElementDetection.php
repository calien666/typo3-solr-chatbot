<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

/**
 * How matching elements of the page HTML mark content elements: as wrappers around their content, as empty anchors
 * before it, or both.
 */
enum ContentElementDetection: string
{
    case Auto = 'auto';
    case Wrapper = 'wrapper';
    case Anchor = 'anchor';
}
