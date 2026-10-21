<?php namespace Hampel\KnownBots\Option;

use XF\Option\AbstractOption;

class StoreUserAgents extends AbstractOption
{
	/**
	 * @return array<string, mixed> the option's sub-options, keyed by name
	 */
	public static function get()
	{
		return \XF::options()->knownbotsStoreUserAgents;
	}

	/**
	 * @return bool
	 */
	public static function isEnabled()
	{
		$storeUserAgents = self::get();
		return $storeUserAgents['enabled'] == 1;
	}

	/**
	 * @return int|numeric-string the days to keep an agent, as stored; 0 means never purge
	 */
	public static function daysUntilPurge()
	{
        $storeUserAgents = self::get();
		return $storeUserAgents['days'] ?? 90;
	}
}
