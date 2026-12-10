<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * A site setting the chatbot needs is missing, empty or not a string.
 */
final class MissingSiteSettingException extends \InvalidArgumentException {}
