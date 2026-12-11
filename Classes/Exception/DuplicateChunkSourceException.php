<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * Two registered chunk sources use the same identifier.
 */
final class DuplicateChunkSourceException extends \LogicException {}
