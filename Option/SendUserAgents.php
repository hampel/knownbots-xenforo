<?php namespace Hampel\KnownBots\Option;

use XF\Option\AbstractOption;

class SendUserAgents extends AbstractOption
{
	/**
	 * @return array<string, mixed> the option's sub-options, keyed by name
	 */
	public static function get()
	{
		return \XF::options()->knownbotsSendUserAgents;
	}

    /**
     * @param array<string, mixed> $optionValue
     *
     * @return bool
     */
    public static function set(array $optionValue)
    {
        return \XF::repository('XF:Option')->updateOption('knownbotsSendUserAgents', $optionValue);
    }

	/**
	 * @return bool
	 */
	public static function isEnabled()
	{
		$sendUserAgents = self::get();
		return $sendUserAgents['enabled'] == 1;
	}

	/**
	 * @return string|null null while sending is turned off
	 */
	public static function validationToken()
	{
        $sendUserAgents = self::get();

        if (!$sendUserAgents['enabled'])
        {
            return null;
        }

		return $sendUserAgents['validation_token'] ?? null;
	}

    /**
     * @return string|null null while sending is turned off
     */
    public static function apiToken()
    {
        $sendUserAgents = self::get();

        if (!$sendUserAgents['enabled'])
        {
            return null;
        }

        return $sendUserAgents['api_token'] ?? null;
    }
}
