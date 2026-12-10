<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * Solr answered a query of this extension with an error.
 */
final class SolrQueryFailedException extends \RuntimeException {}
