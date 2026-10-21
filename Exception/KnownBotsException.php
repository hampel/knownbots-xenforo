<?php namespace Hampel\KnownBots\Exception;

class KnownBotsException extends \Exception
{
    /**
     * @var string the kind of failure, set by each subclass
     */
    protected $type = '';

    /**
     * @param string $action what was being done, e.g. 'fetching bots'
     * @param string|null $message null when XenForo's HTTP reader leaves its by-reference error unset
     * @param int $code the HTTP status, or 0 when there was no response
     */
    public function __construct($action, $message, int $code = 0)
    {
        $codeStr = $code > 0 ? " {$code}" : "";

        parent::__construct("{$this->type} error {$action}:{$codeStr} {$message}", $code);
    }
}
