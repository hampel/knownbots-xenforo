<?php namespace Hampel\KnownBots\Cron;

use Hampel\KnownBots\Option\EmailUserAgents;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\Service\UserAgentMailer;
use Hampel\KnownBots\Service\UserAgentSender;
use Hampel\KnownBots\SubContainer\Log;
use Hampel\KnownBots\Repository\Agent;

class SendAgents
{
    /**
     * @return void
     */
    public static function send()
    {
        $log = self::getLog();

        if (!StoreUserAgents::isEnabled())
        {
            // we're not storing user agents, so nothing to send - silently abort
            $log->notice("Send Agents: storing user agents disabled - aborting");
            return;
        }

        if (!SendUserAgents::isEnabled() && !EmailUserAgents::isEnabled())
        {
            // we're not sending either, so abort
            $log->notice("Send Agents: not configured to send via API or email - aborting");
            return;
        }

        $repo = self::getAgentRepo();

        $agents = $repo->getUserAgentsForSending();
        if (empty($agents))
        {
            $log->info("Send Agents: no user agents to send - aborting");
            return;
        }

        if (SendUserAgents::isEnabled())
        {
            $response = self::sendApi($agents);

            if ($response === false)
            {
                $log->notice("Send Agents: sending via API failed - aborting");
                return;
            }
        }

        if (EmailUserAgents::isEnabled())
        {
            self::sendEmail($agents);
        }

        $rows = $repo->markUserAgentsSent($agents);

        $log->info('Marked user agents sent', compact('rows'));
    }

	/**
	 * @param array<string> $agents
	 * @return mixed the API's decoded response, or false when sending failed
	 */
	public static function sendApi(array $agents)
	{
        $sender = self::getUserAgentSenderService();
        $sender->setApiToken(SendUserAgents::apiToken());
        $sender->setValidationToken(SendUserAgents::validationToken());
        $sender->setUserAgents($agents);

        $count = count($agents);
        self::getLog()->info("Sending user agents via API", compact('count'));

        return $sender->sendUserAgents();
	}

    /**
     * @param array<string> $agents
     * @return int the number of addresses the mail was sent to
     */
    public static function sendEmail(array $agents)
    {
        $address = EmailUserAgents::getAddress();

        $mailer = self::getUserAgentMailerService();
        $mailer->setToEmail($address);
        $mailer->setUserAgents($agents);

        $count = count($agents);
        self::getLog()->info("Sending user agents via email", compact('count', 'address'));

        return $mailer->mailUserAgents();
    }

    /**
     * @return void
     */
    public static function purgeAgents()
    {
        $days = StoreUserAgents::daysUntilPurge();

        if ($days == 0) return; // stop if we're not automatically purging old agents

        $rows = self::getAgentRepo()->purgeUserAgents($days);

        self::getLog()->info("Purged old user agents",  compact('rows', 'days'));
    }

    // -------------------------------------------------------------------

    /**
     * @return UserAgentSender
     */
    protected static function getUserAgentSenderService()
    {
        return \XF::service(UserAgentSender::class);
    }

    /**
     * @return UserAgentMailer
     */
    protected static function getUserAgentMailerService()
    {
        return \XF::service(UserAgentMailer::class);
    }

	/**
	 * @return Log
	 */
	protected static function getLog()
	{
		return \XF::app()->container('knownbots.log');
	}

    /**
     * @return Agent
     */
    protected static function getAgentRepo()
    {
        return \XF::repository(Agent::class);
    }
}
