<?php namespace Hampel\KnownBots\Check;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Cli\Command\Config;
use Hampel\KnownBots\Option\EmailUserAgents;
use Hampel\KnownBots\Option\FetchNewBots;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\Service\ApiTokenChecker;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\XF\Data\Robot;
use XF\App;

/**
 * What known-bots:validate reports, kept apart from the command so that it is one caller of these
 * checks and not the only one.
 *
 * **Each method returns rows of `[outcome, label, detail]`**, where the outcome is ok, warn, fail
 * or skip - the lines the command prints. The other caller is the Admin API, which runs the checks
 * `Listener::adminApiValidate()` declares and returns only the outcomes, never a label or a
 * detail. One class is what stops the command and the endpoint drifting apart.
 *
 * **Every check but apiToken() reads and nothing more**, which is what lets them be declared safe
 * to run over the API. apiToken() reaches the author's API with this forum's credential, and a
 * refusal writes to the server error log, so it is declared without the flag and the command's
 * --unattended skips it. A check that throws is the caller's to report: the command logs it and
 * prints a failure, and the Admin API counts it as one.
 */
class HealthCheck
{
	const OK = 'ok';
	const WARN = 'warn';
	const FAIL = 'fail';
	const SKIP = 'skip';

	/**
	 * A user agent every current definition set recognises as a real browser. If this stops being
	 * recognised the browsers list has a problem, and the consequence is that real visitors get
	 * stored and sent as unidentified agents.
	 */
	const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko)'
		. ' Chrome/131.0.0.0 Safari/537.36';

	/**
	 * Definitions older than this have stopped arriving, whatever the fetch cron says.
	 *
	 * Deliberately generous, because the API publishes a new payload rarely - production's current
	 * payload was built in October 2025 and was still the newest a year later - so a threshold of
	 * weeks or months would warn on every healthy forum, and an alert that always fires is one
	 * nobody reads. Two years is well past any normal gap and is reached only where the fetch has
	 * genuinely never worked, which on a fresh install means the payload bundled with the release.
	 */
	const STALE_DAYS = 730;

	/** @var App */
	protected $app;

	public function __construct(App $app)
	{
		$this->app = $app;
	}

	/**
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function environment()
	{
		// the log sub-container is a silent no-op without the Monolog add-on. Nothing is broken by
		// that - logging is optional here - but nothing this add-on logs is recorded either, which
		// is worth knowing before anyone goes looking for a log entry
		return [
			[self::OK, 'XenForo', \XF::$version],
			$this->app->offsetExists('monolog')
				? [self::OK, 'logging', 'the Monolog Logging Service add-on is installed']
				: [self::SKIP, 'logging', 'no Monolog Logging Service - nothing this add-on logs is recorded'],
		];
	}

	/**
	 * The three stages bot data passes through. Detection reads only the last of them, so a payload
	 * that never reached the code cache leaves the forum running stock XenForo detection - which
	 * looks like the add-on working and finds a fraction of the bots.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function definitions()
	{
		$rows = [];
		$path = 'internal-data://knownbots.json';

		if (!$this->app->fs()->has($path))
		{
			$rows[] = [self::FAIL, 'payload', "{$path} is not there - run known-bots:fetch"];
			$bots = [];
		}
		else
		{
			// loadBots() answers [] for a payload that fails the version and type checks
			$bots = $this->getApi()->loadBots();
			$rows[] = $bots
				? [self::OK, 'payload', count($bots['bots']) . ' bots, built ' . $this->time($bots['built'])]
				: [self::FAIL, 'payload', "{$path} is corrupt or not version 3 - run known-bots:fetch --force"];
		}

		if ($bots)
		{
			$age = (int) floor((\XF::$time - $bots['built']) / 86400);
			$rows[] = $age > self::STALE_DAYS
				? [self::WARN, 'age', "the definitions were built {$age} days ago - check the fetch cron"
					. ' and try known-bots:fetch --force']
				: [self::OK, 'age', "built {$age} day(s) ago"];
		}

		$missing = [];
		$counts = [];
		foreach (Config::CACHE_KEYS AS $key)
		{
			$data = $this->getCache()->loadBotData($key);
			$data === null ? $missing[] = $key : $counts[$key] = count($data);
		}

		if ($missing)
		{
			$rows[] = [self::FAIL, 'code cache', implode(', ', $missing)
				. ' not built - detection has fallen back to stock XenForo. Run known-bots:load'];
		}
		else
		{
			$rows[] = [self::OK, 'code cache', implode(', ', array_map(function ($key, $count)
			{
				return "{$count} {$key}";
			}, array_keys($counts), $counts))];
		}

		foreach ([Failures::FETCH => 'fetch contact', Failures::SEND => 'send contact'] AS $path => $label)
		{
			$rows[] = $this->contact($path, $label);
		}

		// updateBots() sets last-checked to the payload's own build time as it rebuilds the cache,
		// so the two disagreeing means the cache was built from a different payload than the one
		// on disk - editing the JSON by hand is the usual way to get here
		$lastChecked = (int) $this->getCache()->getLastChecked();
		if (!$bots || $missing)
		{
			$rows[] = [self::SKIP, 'cache is current', 'nothing to compare'];
		}
		elseif ($lastChecked == $bots['built'])
		{
			$rows[] = [self::OK, 'cache is current', 'built from the payload on disk'];
		}
		else
		{
			$rows[] = [self::WARN, 'cache is current', 'the code cache was built from a different payload ('
				. ($lastChecked ? $this->time($lastChecked) : 'never recorded')
				. ') than the one on disk - run known-bots:load'];
		}

		return $rows;
	}

	/**
	 * Detection exercised against the definitions this forum actually holds, on the two answers
	 * that matter: a known bot is a bot, and a real browser is not. Nothing is stored - the save
	 * argument is false - so this leaves no row behind.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function detection()
	{
		$rows = [];
		$robot = $this->getRobot();

		$maps = $this->getCache()->loadBotData('maps');
		if (!$maps)
		{
			$rows[] = [self::SKIP, 'a known bot', 'no bot definitions to test against'];
		}
		else
		{
			$needle = (string) array_key_first($maps);
			$expected = $maps[$needle];
			$matched = $robot->userAgentMatchesRobot($needle, false);

			$rows[] = $matched === $expected
				? [self::OK, 'a known bot', "'{$needle}' detected as {$expected}"]
				: [self::FAIL, 'a known bot', "'{$needle}' should be {$expected} and was "
					. ($matched === '' ? 'not detected at all' : var_export($matched, true))];
		}

		// a browser must not be a bot, and must be recognised as a browser. The second half is what
		// decides whether an unknown agent is stored, and userAgentMatchesRobot() cannot reach it
		// with saving off, so it is asked directly
		$asRobot = $robot->userAgentMatchesRobot(self::BROWSER, false);
		if ($asRobot !== '')
		{
			$rows[] = [self::FAIL, 'a real browser', 'a current Chrome user agent was detected as the bot '
				. var_export($asRobot, true)];
		}
		elseif ($robot->userAgentMatchesValidBrowser(self::BROWSER))
		{
			$rows[] = [self::OK, 'a real browser', 'a current Chrome user agent is recognised as a browser'];
		}
		else
		{
			// detection still answers correctly for bots, so this is not a failure - but real
			// visitors will be stored as unidentified and sent to the author
			$rows[] = [self::WARN, 'a real browser', 'a current Chrome user agent is not recognised as a browser'
				. ' - real visitors will be stored as unidentified. Run known-bots:fetch --force'];
		}

		return $rows;
	}

	/**
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function storage()
	{
		if (!StoreUserAgents::isEnabled())
		{
			return [[self::SKIP, 'table', 'storing user agents is off']];
		}

		$db = $this->app->db();
		$rows = (int) $db->fetchOne('SELECT COUNT(*) FROM xf_knownbots_agent');
		$unsent = (int) $db->fetchOne('SELECT COUNT(*) FROM xf_knownbots_agent WHERE sent = 0');

		$days = (int) StoreUserAgents::daysUntilPurge();

		return [
			[self::OK, 'table', "{$rows} row(s), {$unsent} not yet sent"],
			$days > 0
				? [self::OK, 'retention', "{$days} day(s)"]
				: [self::WARN, 'retention', '0 - stored user agents are never purged, so the table only grows'],
		];
	}

	/**
	 * The three cron entries, by name. An upgrade that ran against a partial development copy of
	 * this add-on deleted the purge entry outright, and nothing on any screen says an entry that
	 * should exist is gone - so this is the check that is hardest to do any other way.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function cron()
	{
		$rows = [];
		$entries = $this->app->finder('XF:CronEntry')
			->where('entry_id', array_keys(Config::CRON_ENTRIES))
			->fetch();

		foreach (Config::CRON_ENTRIES AS $entryId => $label)
		{
			$entry = $entries[$entryId] ?? null;

			if (!$entry)
			{
				$rows[] = [self::FAIL, $label, "the {$entryId} cron entry is missing"
					. ' - run xf:addon-rebuild Hampel/KnownBots'];
			}
			elseif (!$entry->active)
			{
				$rows[] = [self::WARN, $label, 'the cron entry is not active, so it will never run'];
			}
			else
			{
				$rows[] = [self::OK, $label, 'active, next ' . ($entry->next_run ? $this->time($entry->next_run) : 'never')];
			}
		}

		// the fetch cron is the only thing that keeps the definitions current on an unattended site
		if (!FetchNewBots::isEnabled())
		{
			$rows[] = [self::WARN, 'fetch new bots', 'the option is off, so the definitions will never be'
				. ' updated - detection will get worse as new bots appear'];
		}

		return $rows;
	}

	/**
	 * The email address list, which may hold several addresses separated by commas or semicolons.
	 * An invalid entry is skipped by the mailer rather than failing the send, so the only way to
	 * learn about one is to look - which is what this does, without sending anything.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function email()
	{
		if (!EmailUserAgents::isEnabled())
		{
			return [[self::SKIP, 'addresses', 'emailing user agents is off']];
		}

		$validator = $this->app->validator(\XF\Validator\Email::class);

		$valid = [];
		$invalid = [];
		// the same split as Service\UserAgentMailer::getValidAddresses()
		foreach (preg_split('/[,;]/', (string) EmailUserAgents::getAddress()) ?: [] AS $address)
		{
			$address = trim($address);
			if ($address === '')
			{
				continue;
			}

			$validator->isValid($address) ? $valid[$address] = $address : $invalid[] = $address;
		}

		if (!$valid)
		{
			return [[self::FAIL, 'addresses', $invalid
				? 'no valid address among ' . count($invalid) . ' entries, so nothing is ever emailed'
				: 'no address set, so nothing is ever emailed']];
		}

		if ($invalid)
		{
			return [[self::WARN, 'addresses', count($valid) . ' valid, and ' . count($invalid)
				. ' that will be skipped and reported in the server error log: ' . implode(', ', $invalid)]];
		}

		return [[self::OK, 'addresses', count($valid) . ' address(es), one email each']];
	}

	/**
	 * What the API is configured with, short of using it. The two config.php overrides are
	 * development-only and point this forum somewhere other than production, which is worth saying
	 * out loud on any forum that has them.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function apiSettings()
	{
		$rows = [];

		if (!SendUserAgents::isEnabled())
		{
			$rows[] = [self::SKIP, 'sending', 'sending user agents is off'];
		}
		else
		{
			$option = SendUserAgents::get();
			$rows[] = [self::OK, 'sending', 'on'];

			$rows[] = ((string) ($option['validation_token'] ?? '')) === ''
				? [self::FAIL, 'validation token', 'not set, so a token can never be issued or renewed'
					. ' - enter the XenForo licence validation token in the options']
				: [self::OK, 'validation token', 'set'];

			$rows[] = ((string) ($option['api_token'] ?? '')) === ''
				? [self::WARN, 'stored API token', 'not set yet - it is issued on the first send or token check']
				: [self::OK, 'stored API token', 'set'];
		}

		$endpoint = (string) $this->getApi()->getEndpoint();
		$rows[] = $this->app->config('knownBotsApi')
			? [self::WARN, 'endpoint', "{$endpoint}, from \$config['knownBotsApi'] - a development"
				. ' override that also trusts the URL. It does not belong on a live forum']
			: [self::OK, 'endpoint', $endpoint];

		$rows[] = $this->app->config('knownBotsDomain')
			? [self::WARN, 'validation domain', $this->getApi()->domain() . ", from \$config['knownBotsDomain']"
				. ' - a development override. It does not belong on a live forum']
			: [self::OK, 'validation domain', (string) $this->getApi()->domain()];

		return $rows;
	}

	/**
	 * The one check that reaches the API. Only the API's answer proves the stored token works, so
	 * the command runs it by default and --unattended skips it; the Admin API never runs it.
	 *
	 * @return list<array{string, string, string}> rows of outcome, label and detail
	 */
	public function apiToken()
	{
		if (!SendUserAgents::isEnabled())
		{
			return [[self::SKIP, 'API token check', 'sending user agents is off']];
		}

		$db = $this->app->db();
		$errorsBefore = (int) $db->fetchOne('SELECT MAX(error_id) FROM xf_error_log');

		$checker = $this->getApiTokenCheckerService();
		$checker->setApiToken(SendUserAgents::apiToken());
		$checker->setValidationToken(SendUserAgents::validationToken());

		// false: do not revalidate. Revalidation writes a new token into the options, and this
		// check reports on the configuration rather than changing it
		$domain = $checker->checkToken(false);

		$failed = $domain === false;
		$error = strtok((string) $checker->getError(), "\n");
		if (!$failed)
		{
			$rows = [[self::OK, 'API token check', "accepted by the API for domain {$domain}"]];
		}
		elseif ($checker->apiWasUnavailable())
		{
			// a server error says nothing about the token or this forum, and revalidating would
			// not help: the next check, or the next send, finds out
			$rows = [[self::WARN, 'API token check', 'the API could not be reached, so the token could not be checked: ' . $error]];
		}
		else
		{
			$rows = [[self::FAIL, 'API token check', 'the API refused it: ' . $error
				. ' - try known-bots:check-token --revalidate']];
		}

		$errors = $db->fetchAll('SELECT message FROM xf_error_log WHERE error_id > ? ORDER BY error_id', $errorsBefore);
		if (!$errors)
		{
			$rows[] = [self::OK, 'server error log', 'nothing logged during the check'];
		}
		elseif ($failed)
		{
			// the refusal above logs its own exception, so these rows are already reported
			$rows[] = [self::SKIP, 'server error log', count($errors) . ' new, accounted for by the failure above'];
		}
		else
		{
			$rows[] = [self::FAIL, 'server error log', count($errors) . ' new: ' . strtok($errors[0]['message'], "\n")];
		}

		return $rows;
	}

	/**
	 * Whether a path to the API has been failing, as the crons and commands recorded it - read
	 * from the cache, so nothing is sent. A failure that may pass warns while it still might, and
	 * fails once it has lasted Failures::GRACE_DAYS, when the server error log has it too.
	 *
	 * @param string $path Failures::FETCH or Failures::SEND
	 * @param string $label
	 *
	 * @return array{string, string, string}
	 */
	protected function contact($path, $label)
	{
		$failures = $this->getCache()->failures();
		$since = $failures->since($path);

		if ($since === null)
		{
			return [self::OK, $label, 'no failure since the last contact with the API'];
		}

		if ($failures->isPersistent($path))
		{
			return [self::FAIL, $label, "no successful contact with the API for {$failures->days($path)} days, since "
				. $this->time($since) . ' - see the server error log'];
		}

		return [self::WARN, $label, 'failing since ' . $this->time($since) . ' - the next run tries again'];
	}

	/**
	 * @param int $timestamp
	 *
	 * @return string
	 */
	protected function time($timestamp)
	{
		return gmdate('d M Y H:i', $timestamp) . ' UTC';
	}

	/**
	 * @return Api
	 */
	protected function getApi()
	{
		return $this->app->container('knownbots.api');
	}

	/**
	 * @return Cache
	 */
	protected function getCache()
	{
		return $this->app->container('knownbots.cache');
	}

	/**
	 * @return Robot
	 */
	protected function getRobot()
	{
		return $this->app->data('XF:Robot');
	}

	/**
	 * @return ApiTokenChecker
	 */
	protected function getApiTokenCheckerService()
	{
		return $this->app->service(ApiTokenChecker::class);
	}
}
