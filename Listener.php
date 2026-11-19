<?php namespace Hampel\KnownBots;

use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\SubContainer\Log;

class Listener
{
	/**
	 * @return void
	 */
	public static function appSetup(\XF\App $app)
	{
		$container = $app->container();

		$container['knownbots.log'] = function(\XF\Container $c) use ($app)
		{
			$class = $app->extendClass(Log::class);
			return new $class($c, $app);
		};

        $container['knownbots.cache'] = function(\XF\Container $c) use ($app)
        {
            $class = $app->extendClass(Cache::class);
            return new $class($c, $app);
        };

        $container['knownbots.api'] = function(\XF\Container $c) use ($app)
        {
            $class = $app->extendClass(Api::class);
            return new $class($c, $app);
        };
	}

	/**
	 * Declares which of this add-on's settings hold a credential, so that a reader of the forum's
	 * configuration can be shown the rest of them. The event is only fired where an add-on
	 * defines it, so this costs nothing on a forum that has none and adds no requirement.
	 *
	 * Both config keys are claimed with no secrets under them - one is an API base URL and the
	 * other a board hostname - because claiming a key is what gets its value shown rather than
	 * withheld. The e-mail option holds a recipient address, which is not a credential.
	 *
	 * @param array<string, mixed> $declarations keyed by add-on id
	 *
	 * @return void
	 */
	public static function adminApiRedaction(array &$declarations)
	{
		$declarations['Hampel/KnownBots'] = [
			'options' => [
				'knownbotsSendUserAgents.validation_token',
				'knownbotsSendUserAgents.api_token',
			],
			'config' => [
				'knownBotsApi' => [],
				'knownBotsDomain' => [],
			],
		];
	}

	/**
	 * Declares known-bots:validate's checks to the Admin API, which runs them over HTTP and returns
	 * only their outcomes. Like the redaction event, it is fired only where the Admin API is
	 * installed, so this adds no requirement.
	 *
	 * Every check but the API token is marked safe to run that way: they read and nothing more. The
	 * token check reaches the author's API with this forum's credential and can write to the server
	 * error log, so the Admin API lists it as skipped, as known-bots:validate --unattended does.
	 *
	 * @param array<string, mixed> $validators keyed by add-on id
	 *
	 * @return void
	 */
	public static function adminApiValidate(array &$validators)
	{
		$validators['Hampel/KnownBots'] = [
			'class' => \Hampel\KnownBots\Check\HealthCheck::class,
			'checks' => [
				'environment' => ['label' => 'Environment', 'method' => 'environment', 'api' => true],
				'definitions' => ['label' => 'Bot definitions and code cache', 'method' => 'definitions', 'api' => true],
				'detection' => ['label' => 'Bot and browser detection', 'method' => 'detection', 'api' => true],
				'storage' => ['label' => 'Stored user agents', 'method' => 'storage', 'api' => true],
				'cron' => ['label' => 'Cron entries', 'method' => 'cron', 'api' => true],
				'email' => ['label' => 'Email recipients', 'method' => 'email', 'api' => true],
				'api_settings' => ['label' => 'API settings', 'method' => 'apiSettings', 'api' => true],
				'api_token' => ['label' => 'API token accepted', 'method' => 'apiToken'],
			],
		];
	}
}
