<?php namespace Hampel\KnownBots\Cron;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Option\FetchNewBots;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Log;

class FetchBots
{
    /**
     * @return void
     */
    public static function fetchBots()
    {
        $log = self::getLogger();

        if (!FetchNewBots::isEnabled())
        {
            $log->info("Fetch new bots: disabled - aborting");
            return;
        }

        try
        {
            self::getApi()->fetchBots();
        }
        catch (KnownBotsException $e)
        {
            // a failure that may pass is a warning, and the next run tries again; one that cannot
            // pass, or has not passed in three days, is reported where the site owner will see it
            $failures = self::getFailures();
            if ($failures->shouldReport($e, Failures::FETCH))
            {
                $log->error('Fetch new bots failed', ['exception' => $e]);
                \XF::logException($e, false, 'Known Bots: ' . $failures->note($e, Failures::FETCH));
            }
            else
            {
                $log->warning('Fetch new bots: the API could not be reached, the next run tries again', ['exception' => $e]);
            }
        }
    }

    /**
     * @return Failures
     */
    protected static function getFailures()
    {
        return \XF::app()->container('knownbots.cache')->failures();
    }

    /**
     * @return Log
     */
    protected static function getLogger()
    {
        return \XF::app()->container('knownbots.log');
    }

    /**
     * @return Api
     */
    protected static function getApi()
    {
        return \XF::app()->container('knownbots.api');
    }
}
