<?php namespace Hampel\KnownBots\Api;

use Hampel\KnownBots\Cache\CacheInterface;
use Hampel\KnownBots\Exception\KnownBotsException;

/**
 * When each path to the API started failing, so that a failure which may pass is a warning only
 * while it plausibly still is passing.
 *
 * Fetching and sending are timed apart: they run from separate crons, and one can work while the
 * other fails. A path's clock starts at its first failure and stops at its next successful
 * contact, and a 304 counts as one. A failure that cannot pass - see
 * KnownBotsException::isTransient() - is reported at once whatever the clock says.
 */
class Failures
{
    const FETCH = 'fetch';

    const SEND = 'send';

    /**
     * The crons run daily, so this is three failed runs in a row - long enough for an outage, a
     * reboot or a network fault to have cleared, and short enough that a fault which is not
     * clearing is reported within the week.
     */
    const GRACE_DAYS = 3;

    /** @var CacheInterface */
    protected $cache;

    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @param string $path self::FETCH or self::SEND
     *
     * @return void
     */
    public function failed($path)
    {
        if ($this->since($path) === null)
        {
            $this->cache->setValue($this->key($path), \XF::$time);
        }
    }

    /**
     * @param string $path
     *
     * @return void
     */
    public function succeeded($path)
    {
        if ($this->since($path) !== null)
        {
            $this->cache->deleteValue($this->key($path));
        }
    }

    /**
     * @param string $path
     *
     * @return int|null when the path started failing, or null when its last contact succeeded
     */
    public function since($path)
    {
        $since = $this->cache->getValue($this->key($path));

        return $since ? (int) $since : null;
    }

    /**
     * @param string $path
     *
     * @return int whole days the path has been failing, 0 when it is not
     */
    public function days($path)
    {
        $since = $this->since($path);

        return $since === null ? 0 : (int) floor((\XF::$time - $since) / 86400);
    }

    /**
     * @param string $path
     *
     * @return bool
     */
    public function isPersistent($path)
    {
        return $this->since($path) !== null && $this->days($path) >= self::GRACE_DAYS;
    }

    /**
     * Whether this failure belongs in the server error log, where a site owner will see it.
     *
     * @param string $path
     *
     * @return bool
     */
    public function shouldReport(KnownBotsException $e, $path)
    {
        return !$e->isTransient() || $this->isPersistent($path);
    }

    /**
     * What to put before the message of a transient failure that is reported because it lasted,
     * so the error log says why something that usually passes is there. Empty otherwise.
     *
     * @param string $path
     *
     * @return string
     */
    public function note(KnownBotsException $e, $path)
    {
        if (!$e->isTransient() || !$this->isPersistent($path))
        {
            return '';
        }

        return "no successful contact with the API for {$this->days($path)} days: ";
    }

    /**
     * @param string $path
     *
     * @return string
     */
    protected function key($path)
    {
        return "failing-since-{$path}";
    }
}
