<?php namespace Hampel\KnownBots\XF\Admin\Controller;

use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Option\EmailUserAgents;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\Service\UserAgentMailer;
use Hampel\KnownBots\Service\UserAgentSender;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\SubContainer\Log;
use Hampel\KnownBots\Repository\Agent;
use Hampel\KnownBots\XF\Data\Robot;

class Tools extends XFCP_Tools
{
    // TODO: move this to its own controller

    /**
     * The page a tool that changes data shows when its link is opened. Only the form's POST does
     * the work: XenForo checks a POST for a CSRF token and an opened link for nothing, so a tool
     * that acted on the link ran from any link to it, and from a stray click, with no question.
     *
     * @param string $confirmRoute the tool's own route, which the form posts back to
     * @param \XF\Phrase $title
     * @param \XF\Phrase $message
     *
     * @return \XF\Mvc\Reply\View
     */
    protected function hampelKnownBotsConfirm($confirmRoute, $title, $message)
    {
        $viewParams = compact('confirmRoute', 'title', 'message');
        return $this->view('Hampel\KnownBots:Tools\Confirm', 'hampel_knownbots_confirm', $viewParams);
    }

	/**
	 * @return \XF\Mvc\Reply\View
	 */
	public function actionHampelKnownBotsList()
	{
		$this->setSectionContext('hampelKnownBotsList');
        $this->assertAdminPermission('knownbots');

		$knownBots = $this->getRobot()->getRobotList();

		ksort($knownBots);

        $updated = $this->getCache()->getLastChecked();

		$viewParams = compact('knownBots', 'updated');

		return $this->view('Hampel\KnownBots:Tools\KnownBotsList', 'hampel_knownbots_list', $viewParams);
	}

    /**
     * @return \XF\Mvc\Reply\Message|\XF\Mvc\Reply\View
     */
    public function actionHampelKnownBotsFetch()
    {
        $this->setSectionContext('hampelKnownBotsList');
        $this->assertAdminPermission('knownbots');

        if (!$this->isPost())
        {
            return $this->hampelKnownBotsConfirm(
                'tools/hampel-knownbots-fetch',
                \XF::phrase('hampel_knownbots_fetch'),
                \XF::phrase('hampel_knownbots_fetch_confirm')
            );
        }

        try
        {
            $botData = $this->getApi()->fetchBots();
        }
        catch (KnownBotsException $e)
        {
            return $this->message(\XF::phrase('hampel_knownbots_error_updating', ['message' => $e->getMessage()]));
        }

        if (is_null($botData))
        {
            return $this->message(\XF::phrase('hampel_knownbots_no_updates_available'));
        }

        if ($botData === false)
        {
            // refused by SubContainer\Api::fetchBots(), which has already logged why
            return $this->message(\XF::phrase('hampel_knownbots_bot_data_refused'));
        }

        $lang = \XF::language();
        $maps = $lang->numberFormat(count($botData['maps']));
        $bots = $lang->numberFormat(count($botData['bots']));
        $browsers = $lang->numberFormat(count($botData['browsers']));

        return $this->message(\XF::phrase('hampel_knownbots_successfully_updated', compact('maps', 'bots', 'browsers')));
    }

	/**
	 * @return \XF\Mvc\Reply\View
	 */
	public function actionHampelKnownBotsDetect()
	{
		$this->setSectionContext('hampelKnownBotsDetect');
        $this->assertAdminPermission('knownbots');

		$useragent = '';
		$botInfo = [];
        $status = '';

		if ($this->isPost())
		{
			$robots = $this->getRobot();

			$useragent = $this->filter('useragent', 'str');

			$robot = $robots->userAgentMatchesRobot($useragent, false, false);

			if (!empty($robot))
			{
                $status = 'bot';
				$botInfo = $robots->getRobotInfo($robot);
                if (!$botInfo)
                {
                    $botInfo = ['title' => $robot, 'link' => ''];
                }
			}
            elseif ($robots->userAgentMatchesIgnored($useragent))
            {
                $status = 'ignored';
            }
            elseif ($robots->userAgentMatchesValidBrowser($useragent))
            {
                $status = 'browser';
            }
            else
            {
                $status = 'unknown';
            }
		}

		$viewParams = compact('useragent', 'botInfo', 'status');
		return $this->view('Hampel\KnownBots:Tools\KnownBotsDetect', 'hampel_knownbots_detect', $viewParams);
	}

	/**
	 * @return \XF\Mvc\Reply\View
	 */
	public function actionHampelKnownBotsNew()
	{
		$this->setSectionContext('hampelKnownBotsNew');
        $this->assertAdminPermission('knownbots');

        $data = $this->getRobot();
		$newBots = $this->getAgentRepo()->getUserAgentsForDisplay();

        $bots = [];
        $unidentified = [];

        foreach ($newBots as $bot)
        {
            if ($bot->robot_key)
            {
                $robot = $data->getRobotInfo($bot->robot_key);

                $info = [
                    'user_agent' => $bot->user_agent,
                    'title' => $robot['title'] ?? $bot->robot_key,
                    'link' => $robot['link'] ?? '',
                ];

                $bots[$info['title']] = $info;
            }
            else
            {
                $unidentified[] = $bot->user_agent;
            }
        }

        ksort($bots, SORT_NATURAL | SORT_FLAG_CASE);
        natcasesort($unidentified);

		$viewParams = compact('bots', 'unidentified');
		return $this->view('Hampel\KnownBots:Tools\KnownBotsNew', 'hampel_knownbots_new', $viewParams);
	}

	/**
	 * @return \XF\Mvc\Reply\Message|\XF\Mvc\Reply\View
	 */
	public function actionHampelKnownBotsSend()
	{
		$this->setSectionContext('hampelKnownBotsNew');
        $this->assertAdminPermission('knownbots');

        if (!$this->isPost())
        {
            return $this->hampelKnownBotsConfirm(
                'tools/hampel-knownbots-send',
                \XF::phrase('hampel_knownbots_send_agents'),
                \XF::phrase('hampel_knownbots_send_confirm')
            );
        }

		$repo = $this->getAgentRepo();

        $agents = $repo->getUserAgentsForSending();
        if (empty($agents))
        {
            return $this->message(\XF::phrase('hampel_knownbots_email_none_found'));
        }

        if (SendUserAgents::isEnabled())
        {
            $response = $this->sendApi($agents);

            if ($response === false)
            {
                return $this->message(\XF::phrase('hampel_knownbots_sending_api_failed'));
            }
        }

        if (EmailUserAgents::isEnabled())
        {
            $this->sendEmail($agents);
        }

        $rows = $repo->markUserAgentsSent($agents);

		return $this->message(\XF::phrase('hampel_knownbots_agents_sent', compact('rows')));
	}

    /**
     * @return \XF\Mvc\Reply\Message|\XF\Mvc\Reply\View
     */
    public function actionHampelKnownBotsPurge()
    {
        $this->setSectionContext('hampelKnownBotsNew');
        $this->assertAdminPermission('knownbots');

        $days = StoreUserAgents::daysUntilPurge();

        if ($days == 0)
        {
            // a retention of zero means never purge - say so, rather than returning no reply at
            // all, which leaves XenForo with nothing to render
            return $this->message(\XF::phrase('hampel_knownbots_purge_disabled'));
        }

        if (!$this->isPost())
        {
            return $this->hampelKnownBotsConfirm(
                'tools/hampel-knownbots-purge',
                \XF::phrase('hampel_knownbots_purge'),
                \XF::phrase('hampel_knownbots_purge_confirm', ['days' => $days])
            );
        }

        $rows = self::getAgentRepo()->purgeUserAgents($days);

        return $this->message(\XF::phrase('hampel_knownbots_deleted', compact('rows', 'days')));
    }

    /**
     * @return \XF\Mvc\Reply\Message|\XF\Mvc\Reply\View
     */
    public function actionHampelKnownBotsClear()
    {
        $this->setSectionContext('hampelKnownBotsNew');
        $this->assertAdminPermission('knownbots');

        if (!$this->isPost())
        {
            return $this->hampelKnownBotsConfirm(
                'tools/hampel-knownbots-clear',
                \XF::phrase('hampel_knownbots_clear'),
                \XF::phrase('hampel_knownbots_clear_confirm')
            );
        }

        $rows = self::getAgentRepo()->clearAllUserAgents();

        return $this->message(\XF::phrase('hampel_knownbots_cleared', compact('rows')));
    }

	/**
	 * @return \XF\Mvc\Reply\View
	 */
	public function actionHampelKnownBotsMd()
	{
        $this->assertAdminPermission('knownbots');

		$robot = $this->getRobot();

		$agents = $robot->getRobotUserAgents();
		ksort($agents);

		$bots = [];

		foreach ($agents as $agent)
		{
			$bots[$agent] = $robot->getRobotInfo($agent);
		}

		$updated = $this->getCache()->getLastChecked();

		$viewParams = compact('bots', 'updated');

		return $this->view('Hampel\KnownBots:Tools\KnownBotsGenerateMd', 'hampel_knownbots_md', $viewParams);
	}


	// -----------------------------------------------------------------------

    /**
     * @param array<string> $agents
     *
     * @return mixed the decoded API response, or false when sending failed
     */
    public function sendApi(array $agents)
    {
        $sender = $this->getUserAgentSenderService();
        $sender->setApiToken(SendUserAgents::apiToken());
        $sender->setValidationToken(SendUserAgents::validationToken());
        $sender->setUserAgents($agents);

        $count = count($agents);
        $this->getLog()->info("Sending user agents via API", compact('count'));

        return $sender->sendUserAgents();
    }

    /**
     * @param array<string> $agents
     *
     * @return int the number of addresses the mail was sent to
     */
    public function sendEmail(array $agents)
    {
        $address = EmailUserAgents::getAddress();

        $mailer = $this->getUserAgentMailerService();
        $mailer->setToEmail($address);
        $mailer->setUserAgents($agents);

        $count = count($agents);
        $this->getLog()->info("Sending user agents via email", compact('count', 'address'));

        return $mailer->mailUserAgents();
    }

    /**
     * @param int $timestamp
     *
     * @return string
     */
    protected function formatTime($timestamp)
    {
        $dt = new \DateTime();
        $dt->setTimezone(\XF::language()->getTimeZone());
        $dt->setTimestamp($timestamp);
        return $dt->format(\DateTimeInterface::COOKIE);
    }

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
	protected function getLog()
	{
		return $this->app['knownbots.log'];
	}

	/**
	 * @return Robot
	 */
	protected function getRobot()
	{
		return $this->app()->data('XF:Robot');
	}

    /**
     * @return Cache
     */
    protected function getCache()
    {
        return $this->app['knownbots.cache'];
    }

    /**
     * @return Api
     */
    protected function getApi()
    {
        return $this->app['knownbots.api'];
    }

    /**
     * @return Agent
     */
    protected function getAgentRepo()
    {
        return $this->app->repository(Agent::class);
    }
}

