<?php namespace Hampel\KnownBots\Seed;

use Hampel\KnownBots\Factory\AgentFactory;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\Seeder\Seed\AbstractSeeder;

/**
 * Stored user agents in whatever numbers a check needs: the reprocessing after a fetch, the purge
 * cron and the send cron all scale with the table, and a development forum holds a few hundred.
 *
 *     php cmd.php seeder:run Hampel/KnownBots:Agent -p unidentified=100000 -p browsers=5000
 *
 * Parameters:
 *
 *     unidentified  agents this forum's detection does not recognise, stored with no robot key -
 *                   what the add-on collects and sends (1000)
 *     bots          crawlers it does recognise, stored with their robot key (100)
 *     browsers      real browsers stored with no robot key, as 6.3.0 stored every visitor on a
 *                   forum upgraded from XenForo 1; reprocessing deletes them. A ceiling: Faker's
 *                   browser strings repeat, and a repeat is one row (0)
 *     unsent        the percentage of rows not yet sent, which the send cron posts to the
 *                   KnownBots API (0)
 *     days          last seen across this many days back from today; more than the retention
 *                   period gives the purge cron rows to delete (30)
 *
 * Run it in a sandbox whose knownBotsApi is pinned to an address nothing answers on whenever
 * unsent is above 0, since the send cron is what reads those rows.
 */
class AgentSeeder extends AbstractSeeder
{
	public function notices(): array
	{
		if ($this->count('unsent', 0) > 0 && SendUserAgents::isEnabled())
		{
			return ['Sending user agents is on, so the send cron will post the unsent rows to the KnownBots API'
				. ' at ' . \XF::app()->container('knownbots.api')->getEndpoint() . ' - seed this in a sandbox'
				. ' with $config[\'knownBotsApi\'] pinned to an address nothing answers on'];
		}

		return [];
	}

	/**
	 * @return void
	 */
	public function run()
	{
		// settle everything that was asked for before making anything, so a mistake in it leaves
		// nothing behind
		$factory = AgentFactory::new()
			->unidentified($this->count('unidentified', 1000))
			->bots($this->count('bots', 100))
			->browsers($this->count('browsers', 0))
			->unsent(min(100, $this->count('unsent', 0)) / 100)
			->days($this->count('days', 30));

		$factory->create();
	}
}
