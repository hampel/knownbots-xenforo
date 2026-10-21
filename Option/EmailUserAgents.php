<?php namespace Hampel\KnownBots\Option;

use XF\Option\AbstractOption;

class EmailUserAgents extends AbstractOption
{
	/**
	 * @return array<string, mixed> the option's sub-options, keyed by name
	 */
	public static function get()
	{
		return \XF::options()->knownbotsEmailUserAgents;
	}

	/**
	 * @return bool
	 */
	public static function isEnabled()
	{
		$emailNewBots = self::get();
		return $emailNewBots['enabled'] == 1;
	}

	/**
	 * @return string the configured address list, or the board's contact address when none is set
	 */
	public static function getAddress()
	{
		$emailNewBots = self::get();

        if (empty($emailNewBots['email']))
        {
            return \XF::options()->contactEmailAddress;
        }

        return $emailNewBots['email'];
	}
}
