<?php namespace Hampel\KnownBots\Exception;

class RequestException extends KnownBotsException
{
    /** @var string */
    protected $type = 'Request';

    /**
     * cURL errors that mean the host could not be reached or answered nothing usable on this
     * attempt: 6 could not resolve the host, 7 could not connect, 28 timed out, 52 empty reply,
     * 56 connection reset. Any of them can be a passing fault or a permanent one, such as a
     * firewall, and only how long it lasts tells them apart. A certificate or TLS failure is not
     * among them: it repeats until someone renews a certificate or a CA bundle.
     */
    const TRANSIENT_CURL_ERRORS = [6, 7, 28, 52, 56];

    /**
     * @return bool
     */
    public function isTransient()
    {
        // XenForo's untrusted reader resolves the host itself and reports a failure this way
        // before cURL runs
        if (strpos($this->detail, 'The URL is not requestable (dns)') === 0)
        {
            return true;
        }

        return preg_match('/^cURL error (\d+):/', $this->detail, $match) === 1
            && in_array((int) $match[1], self::TRANSIENT_CURL_ERRORS, true);
    }
}
