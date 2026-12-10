<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * The Solr core has no text-to-vector model store, usually because the language-models module is not enabled.
 */
final class ModelStoreNotAvailableException extends \RuntimeException {}
