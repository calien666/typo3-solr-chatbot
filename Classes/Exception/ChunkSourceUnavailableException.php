<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * A chunk source cannot read the text of a document this time. The document keeps its chunks.
 */
final class ChunkSourceUnavailableException extends \RuntimeException {}
