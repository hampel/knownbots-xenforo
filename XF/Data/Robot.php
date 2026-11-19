<?php namespace Hampel\KnownBots\XF\Data;

use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\Repository\Agent;
use Hampel\KnownBots\SubContainer\Log;

class Robot extends XFCP_Robot
{
	/**
	 * @return array<string, string> lowercase search string => robot key
	 */
	public function getRobotUserAgents()
	{
	    $maps = $this->loadBotData('maps');

	    return $maps ?? parent::getRobotUserAgents();
	}

    /**
     * @param string $userAgent
     * @param bool $save store the user agent, if storing is turned on
     * @param bool $stopIfLoggedIn stop after the bot checks for a logged-in visitor
     *
     * @return string the robot key, or an empty string when the agent is not a known bot
     */
    public function userAgentMatchesRobot($userAgent, $save = true, $stopIfLoggedIn = true)
	{
        // 1. bot search key match
		if ($robotName = $this->userAgentMatchesSimpleBot($userAgent))
		{
			// we found a robot
            $this->saveUserAgent($save, $userAgent, $robotName);

			return $robotName;
		}

        // 2. bot regex "complex" match
        if ($robotName = $this->userAgentMatchesComplexBot($userAgent))
        {
            // we found a complex bot match
            $this->saveUserAgent($save, $userAgent, $robotName);

            return $robotName;
        }

        // 3. stop now if we have a valid user
        if ($stopIfLoggedIn && \XF::visitor()->user_id)
        {
            // if they're logged in, they are almost certainly not a bot
            // we'll still check for bots first, just in case - but we won't bother continuing looking for a valid
            // browser or ignored user agent, etc. This will speed up processing for members, while visitors will still
            // undergo the additional checks
            return '';
        }

        // 4. stop now if we aren't going to be storing user agents
        if (!$save || !StoreUserAgents::isEnabled())
        {
            // if we're not going to store the user agents for further analysis, there's no point continuing
            return '';
        }

        // 5. stop if the user agent matches any of our ignored regex searches
        if ($this->userAgentMatchesIgnored($userAgent))
        {
            // we found an ignored user agent, we don't know what these UA's belong to, so we won't explicitly
            // categorise them and won't save them either
            return '';
        }

        // 6. stop if we consider this to be a valid browser user agent
        if ($this->userAgentMatchesValidBrowser($userAgent))
        {
            // we found a valid user browser
            return '';
        }

        // 7. if we got this far, we don't know what this user agent is, so add it to the database for later analysis
        $this->saveUserAgent($save, $userAgent);
        return '';
	}

	/**
	 * @return array<string, array<string, mixed>> robot key => its details
	 */
	public function getRobotList()
	{
        $bots = $this->loadBotData('bots');

        return $bots ?? parent::getRobotList();
	}

    // -------------------------------------------------------------

    /**
     * @param bool $save
     * @param string $userAgent
     * @param string|null $robot_key null for an agent not identified as a bot
     *
     * @return void
     */
    protected function saveUserAgent($save, $userAgent, $robot_key = null)
    {
        if ($save && StoreUserAgents::isEnabled())
        {
            $rowsAffected = $this->getAgentRepo()->addUserAgent($userAgent, $robot_key);

            $actions = [0 => 'skipped', 1 => 'added', 2 => 'updated'];

            // this runs on every unrecognised guest page view, so it stays at debug - and it
            // carries a user agent, which is why the documentation says what this level logs.
            // The message is a constant because that is what a log store groups and counts on
            $this->getLog()->debug('Stored user agent', [
                'action' => $actions[$rowsAffected],
                'user_agent' => $userAgent,
                'robot_key' => $robot_key,
            ]);
        }
    }

    /**
     * @return array<string, string> regex => robot key
     */
    protected function getComplexBots()
    {
        $complex = $this->loadBotData('complex');

        return $complex ?? [];
    }

    /**
     * @return array<int, string> regexes
     */
    public function getIgnored()
    {
        $ignored = $this->loadBotData('ignored');

        return $ignored ?? [];
    }

    /**
     * @return array<int, string> regexes
     */
    protected function getBrowsers()
    {
        $browsers = $this->loadBotData('browsers');

        return $browsers ?? [];
    }

    /**
     * @param string $userAgent
     *
     * @return string|null the robot key
     */
    protected function userAgentMatchesSimpleBot($userAgent)
    {
        $userAgent = strtolower($userAgent);

        foreach ($this->getRobotUserAgents() as $search => $bot)
        {
            // assume all search strings are already lowercase
            if (strpos($userAgent, $search) !== false)
            {
                return $bot;
            }
        }

        return null;
    }

    /**
     * @param string $userAgent
     *
     * @return string|null the robot key
     */
    protected function userAgentMatchesComplexBot($userAgent)
    {
        foreach ($this->getComplexBots() as $regex => $bot)
        {
            if (preg_match('#' . $regex . '#i', $userAgent, $match))
            {
                return $bot;
            }
        }

        return null;
    }

    /**
     * @param string $userAgent
     *
     * @return bool
     */
    public function userAgentMatchesIgnored($userAgent)
    {
        foreach ($this->getIgnored() as $regex)
        {
            if (preg_match('#' . $regex . '#i', $userAgent, $match))
            {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool true when stripping every browser pattern leaves nothing behind
     */
    public function userAgentMatchesValidBrowser(string $userAgent)
    {
        $browsers = $this->getBrowsers();
        if (empty($browsers))
        {
            // something went wrong with our browser list - just continue
            return false;
        }

        $searches = array_map(function ($item) {
            return "#{$item}#i";
        }, $browsers);

        $remainder = preg_replace($searches, '', $userAgent);
        if ($remainder === null)
        {
            // a pattern failed to run - the backtrack limit, typically - so nothing is known
            // about this agent; treat it as unrecognised rather than as a browser
            return false;
        }

        return empty(trim(trim(trim($remainder), '()[]{};-"\'')));
    }

    /**
     * @param string $type maps, bots, complex, ignored or browsers
     *
     * @return ($type is 'bots' ? array<string, array<string, string|null>>|null : ($type is 'ignored'|'browsers' ? array<int, string>|null : array<string, string>|null))
     */
    protected function loadBotData($type)
    {
        return $this->getCache()->loadBotData($type);
    }

    /**
     * @param bool $onlyNull only the agents not yet identified as a bot
     *
     * @return void
     */
    public function reprocessUserAgents($onlyNull = true)
    {
        $log = $this->getLog();
        $repo = $this->getAgentRepo();
        $scope = $onlyNull ? 'unknown' : 'all';
        $counts = ['updated' => 0, 'skipped' => 0, 'deleted_ignored' => 0, 'deleted_browser' => 0, 'unrecognised' => 0];
        $total = 0;
        $after = null;

        // in batches, so memory stays flat however many agents a forum has stored
        while ($agents = $repo->getUserAgentsForReprocessing($onlyNull, $after))
        {
            $after = end($agents);
            $total += count($agents);

            foreach ($agents as $user_agent)
            {
                $robot_key = $this->userAgentMatchesRobot($user_agent, false, false);
                if (!empty($robot_key))
                {
                    // add the robot info to the database if it has changed, but don't update the last_updated time
                    $rowsAffected = $repo->addUserAgent($user_agent, $robot_key, false);

                    if ($rowsAffected == 2)
                    {
                        $counts['updated']++;
                        $log->debug('Reprocessed user agent', ['action' => 'updated'] + compact('user_agent', 'robot_key'));
                    }
                    elseif ($rowsAffected == 0)
                    {
                        $counts['skipped']++;
                        $log->debug('Reprocessed user agent', ['action' => 'skipped'] + compact('user_agent', 'robot_key'));
                    }
                }
                elseif ($this->userAgentMatchesIgnored($user_agent))
                {
                    // delete ignored user agents
                    $repo->deleteUserAgent($user_agent);
                    $counts['deleted_ignored']++;
                    $log->debug('Reprocessed user agent', ['action' => 'deleted_ignored'] + compact('user_agent'));
                }
                elseif ($this->userAgentMatchesValidBrowser($user_agent))
                {
                    // we have a valid browser, delete the user agent
                    $repo->deleteUserAgent($user_agent);
                    $counts['deleted_browser']++;
                    $log->debug('Reprocessed user agent', ['action' => 'deleted_browser'] + compact('user_agent'));
                }
                else
                {
                    $counts['unrecognised']++;
                    $log->debug('Reprocessed user agent', ['action' => 'unrecognised'] + compact('user_agent'));
                }
            }
        }

        if ($total > 0)
        {
            // the loop reports its summary; the lines inside it are the item-level trace
            $log->info('Reprocessed user agents', ['scope' => $scope, 'total' => $total] + $counts);
        }
    }

    /**
     * @return Cache
     */
    protected function getCache()
    {
        return \XF::app()->container('knownbots.cache');
    }

    /**
     * @return Agent
     */
    protected function getAgentRepo()
    {
        return \XF::repository(Agent::class);
    }

    /**
     * @return Log
     */
    protected function getLog()
    {
        return \XF::app()->container('knownbots.log');
    }
}
