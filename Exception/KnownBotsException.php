<?php namespace Hampel\KnownBots\Exception;

class KnownBotsException extends \Exception
{
    /**
     * @var string the kind of failure, set by each subclass
     */
    protected $type = '';

    /**
     * @var string what went wrong, as the HTTP reader or the status line gave it
     */
    protected $detail = '';

    /**
     * @param string $action what was being done, e.g. 'fetching bots'
     * @param string|null $message null when XenForo's HTTP reader leaves its by-reference error unset
     * @param int $code the HTTP status, or 0 when there was no response
     */
    public function __construct($action, $message, int $code = 0)
    {
        $codeStr = $code > 0 ? " {$code}" : "";
        $this->detail = (string) $message;

        parent::__construct("{$this->type} error {$action}:{$codeStr} {$message}", $code);
    }

    /**
     * Whether this failure can pass by itself, so that the next run may succeed with nothing
     * changed. One that can is a warning until it has lasted long enough to say it is not passing;
     * one that cannot is reported at once, because nothing will fix it but someone acting.
     *
     * @return bool
     */
    public function isTransient()
    {
        return false;
    }
}
