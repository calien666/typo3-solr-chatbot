<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * Thrown when something writes to a response stream that only sends what it was built with.
 */
final class StreamNotWritableException extends \RuntimeException {}
