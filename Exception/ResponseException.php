<?php namespace Hampel\KnownBots\Exception;

/**
 * The API answered 200 with a body that is not JSON - a proxy, a captive portal or a firewall
 * page answering in its place. It repeats until whatever is in the way is removed.
 */
class ResponseException extends KnownBotsException
{
    /** @var string */
    protected $type = 'Response';
}
