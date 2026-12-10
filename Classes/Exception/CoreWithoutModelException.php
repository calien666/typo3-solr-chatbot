<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * The old embedding model was removed from a Solr core, but the new one could not be stored: the core has no model
 * until the upload is repeated.
 */
final class CoreWithoutModelException extends \RuntimeException {}
