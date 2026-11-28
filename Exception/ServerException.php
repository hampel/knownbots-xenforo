<?php namespace Hampel\KnownBots\Exception;

class ServerException extends KnownBotsException
{
    /** @var string */
    protected $type = 'Server';

    /**
     * A 5xx: the API down or overloaded.
     *
     * @return bool
     */
    public function isTransient()
    {
        return true;
    }
}
