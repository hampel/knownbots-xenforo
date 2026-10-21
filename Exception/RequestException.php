<?php namespace Hampel\KnownBots\Exception;

class RequestException extends KnownBotsException
{
    /** @var string */
    protected $type = 'Request';
}
