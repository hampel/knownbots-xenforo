<?php namespace Hampel\KnownBots\Factory;

use Hampel\KnownBots\XF\Data\Robot;
use Hampel\Seeder\Factory\AbstractBulkFactory;

/**
 * Stored user agents, written in bulk so that a forum can hold as many as a busy one does: the
 * memory fault fixed in 6.3.2 needed hundreds of thousands to show, and no forum here had them.
 *
 *     AgentFactory::new()
 *         ->unidentified(100000)   // what detection does not recognise - what the add-on collects
 *         ->bots(500)              // crawlers, stored with their robot key
 *         ->browsers(5000)         // real browsers stored as unidentified, which reprocessing deletes
 *         ->unsent(0.2)            // the share the send cron would post; 0 unless asked
 *         ->days(120)              // last seen across the last 120 days
 *         ->create();
 *
 * **Every row is classified by this forum's own detection**, `XF:Robot` as this add-on extends
 * it, with saving off: a bot row is one it recognises and keys as it would, an unidentified row
 * one it stores, and a browser row one it takes for a browser. Definitions differ between
 * forums, so an agent that would land in the wrong group is drawn again rather than written.
 *
 * **No row is unsent unless asked for.** An unsent row is what the send cron posts to the
 * KnownBots API, so seeding them on a forum with sending on is seeding an outbound request.
 *
 * The rows are the table's and nothing else's: no entity is saved, so `Entity\Agent::_preSave()`
 * does not move each date to today, which is the point of setting them here.
 *
 * **No agent is longer than Seeder can record.** The key of a row here is the user agent itself,
 * up to 512 bytes. Seeder 1.0.0b12 records keys up to 1024 bytes and refuses a longer one; before
 * it, the column was narrower and a longer key was recorded truncated, so seeder:clean could not
 * find it and left the row behind - seen on 2026-11-19. So the width is read from Seeder's schema
 * and anything longer is drawn again, which guards an older Seeder and costs nothing on a newer.
 */
class AgentFactory extends AbstractBulkFactory
{
	protected $entity = 'Hampel\KnownBots:Agent';

	/** how many draws one row may take before the forum's definitions are blamed */
	private const TRIES = 50;

	/** @var int */
	protected $unidentified = 0;

	/** @var int */
	protected $bots = 0;

	/** @var int */
	protected $browsers = 0;

	/** @var float */
	protected $unsent = 0.0;

	/** @var int */
	protected $days = 30;

	/**
	 * @return static
	 */
	public function unidentified(int $count)
	{
		$factory = clone $this;
		$factory->unidentified = max(0, $count);

		return $factory;
	}

	/**
	 * @return static
	 */
	public function bots(int $count)
	{
		$factory = clone $this;
		$factory->bots = max(0, $count);

		return $factory;
	}

	/**
	 * Real browsers stored with no robot key, as 6.3.0 stored every visitor on a forum upgraded
	 * from XenForo 1. Reprocessing deletes them, which makes them the rows to seed when testing it.
	 *
	 * The count is a ceiling: Faker draws from a fixed set of browser strings, and a repeat is the
	 * same row. 5000 asked for made 4579 on 2026-11-20, so read the table rather than the count.
	 *
	 * @return static
	 */
	public function browsers(int $count)
	{
		$factory = clone $this;
		$factory->browsers = max(0, $count);

		return $factory;
	}

	/**
	 * @param float $share of every row, 0 to 1
	 *
	 * @return static
	 */
	public function unsent(float $share)
	{
		if ($share < 0 || $share > 1)
		{
			throw new \InvalidArgumentException('The unsent share must be from 0 to 1');
		}

		$factory = clone $this;
		$factory->unsent = $share;

		return $factory;
	}

	/**
	 * Spread the rows' last-seen dates across this many days back from today, each at midnight
	 * as the add-on stores them. More days than the retention period gives the purge cron work.
	 *
	 * @return static
	 */
	public function days(int $days)
	{
		$factory = clone $this;
		$factory->days = max(1, $days);

		return $factory;
	}

	/**
	 * @return iterable<array<string, mixed>>
	 */
	protected function rows(): iterable
	{
		$robot = $this->robot();
		$width = $this->recordableLength();
		$faker = $this->context()->faker;
		$serial = 0;

		for ($i = 0; $i < $this->unidentified; $i++)
		{
			yield $this->row($this->draw($width, function () use ($faker, &$serial)
			{
				$serial++;

				return sprintf('%s%s/%d.%d.%d (%s; build %d)',
					ucfirst($faker->lexify('????')), ucfirst($faker->lexify('?????')),
					$faker->numberBetween(1, 19), $faker->numberBetween(0, 9), $faker->numberBetween(0, 99),
					$faker->randomElement(['Linux x86_64', 'Windows NT 10.0', 'Darwin', 'FreeBSD']), $serial);
			}, function ($agent) use ($robot)
			{
				return $robot->userAgentMatchesRobot($agent, false) === ''
					&& !$robot->userAgentMatchesIgnored($agent)
					&& !$robot->userAgentMatchesValidBrowser($agent);
			}), null);
		}

		for ($i = 0; $i < $this->bots; $i++)
		{
			$key = '';
			$agent = $this->draw($width, function () use ($faker, &$serial)
			{
				// a crawler's own string, made unique the way real ones differ: by a version
				$serial++;

				return $faker->crawlerUserAgent() . " r{$serial}";
			}, function ($agent) use ($robot, &$key)
			{
				$key = $robot->userAgentMatchesRobot($agent, false);

				return $key !== '' && strlen($key) <= 25;
			});

			yield $this->row($agent, $key);
		}

		for ($i = 0; $i < $this->browsers; $i++)
		{
			yield $this->row($this->draw($width, function () use ($faker)
			{
				return $faker->browserUserAgent();
			}, function ($agent) use ($robot)
			{
				return $robot->userAgentMatchesRobot($agent, false) === ''
					&& $robot->userAgentMatchesValidBrowser($agent);
			}), null);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function row(string $agent, ?string $robotKey): array
	{
		$faker = $this->context()->faker;
		$daysAgo = $faker->numberBetween(0, $this->days - 1);
		$today = getdate(\XF::$time);

		return [
			'user_agent' => substr($agent, 0, 512),
			'robot_key' => $robotKey,
			'last_updated' => mktime(0, 0, 0, $today['mon'], $today['mday'] - $daysAgo, $today['year']),
			// randomFloat() can return 1.0, which no share below it selects: so a share of 1 is
			// every row rather than all but about one in 10,000
			'sent' => $this->unsent >= 1 || $faker->randomFloat(4, 0, 1) < $this->unsent ? 0 : 1,
		];
	}

	/**
	 * @param int $width the longest agent Seeder can record
	 * @param callable(): string $make
	 * @param callable(string): bool $accept
	 */
	protected function draw(int $width, callable $make, callable $accept): string
	{
		for ($tries = 0; $tries < self::TRIES; $tries++)
		{
			$agent = $make();
			if (strlen($agent) <= $width && $accept($agent))
			{
				return $agent;
			}
		}

		throw new \RuntimeException('Drew ' . self::TRIES . ' agents in a row that were longer than the'
			. " {$width} bytes Seeder can record or that this forum's bot definitions sent to the wrong group"
			. ' - run known-bots:validate');
	}

	/**
	 * The width of the column Seeder records a row's key in, at most the 512 bytes a user agent is
	 * stored in. This reads Seeder's own schema, which is its business and may change: a column
	 * that cannot be read falls back to 100 bytes, the narrowest it has been.
	 */
	protected function recordableLength(): int
	{
		$column = \XF::db()->fetchRow("SHOW COLUMNS FROM xf_hampel_seeder_record LIKE 'entity_id'");
		$type = is_array($column) ? (string) ($column['Type'] ?? '') : '';

		return preg_match('/\((\d+)\)/', $type, $match) ? min(512, (int) $match[1]) : 100;
	}

	protected function robot(): Robot
	{
		/** @var Robot $robot */
		$robot = \XF::app()->data('XF:Robot');

		return $robot;
	}
}
