<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Exception;

/**
 * A site setting of the chatbot has a value that cannot work, alone or together with another setting.
 */
final class InvalidSiteSettingException extends \InvalidArgumentException {}
