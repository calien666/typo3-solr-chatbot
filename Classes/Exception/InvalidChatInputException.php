<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * The body of a chat request is not valid; the endpoint answers it with status 400.
 */
final class InvalidChatInputException extends \InvalidArgumentException {}
