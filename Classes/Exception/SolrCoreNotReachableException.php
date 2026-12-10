<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * A Solr core did not answer at all, for example because its host refused the connection.
 */
final class SolrCoreNotReachableException extends \RuntimeException {}
