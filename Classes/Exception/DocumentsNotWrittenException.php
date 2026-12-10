<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * Solr refused or did not answer an update with documents of this extension.
 */
final class DocumentsNotWrittenException extends \RuntimeException {}
