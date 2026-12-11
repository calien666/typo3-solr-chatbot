<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * The chatbot block of an index queue configuration cannot be used.
 */
final class InvalidRecordChunkMappingException extends \InvalidArgumentException {}
