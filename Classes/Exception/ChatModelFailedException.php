<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * The chat model did not answer, refused the request or broke off its answer.
 */
final class ChatModelFailedException extends \RuntimeException {}
