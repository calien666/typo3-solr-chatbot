<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * Solr refused to remove, store or activate the embedding model of a core.
 */
final class ModelUploadFailedException extends \RuntimeException {}
