<?php

namespace Hampel\KnownBots;

use Hampel\KnownBots\SubContainer\Api;
use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Alter;
use XF\Db\Schema\Create;
use XF\Util\File;

class Setup extends AbstractSetup
{
	use StepRunnerUpgradeTrait;

    const BOTPATH = 'internal-data://knownbots.json';

	/**
	 * @param array<string, mixed> $stepParams
	 *
	 * @return null|\XF\AddOn\StepResult
	 */
	public function install(array $stepParams = [])
	{
        $this->createAgentTable();

        return null;
	}

    /**
     * @param array<string, mixed> $stateChanges
     *
     * @return void
     */
    public function postInstall(array &$stateChanges)
    {
        $this->seedBots();

        $this->randomizeFetchCron();
        $this->randomizeSendCron();
    }

    // ################################ UPGRADE ##################

    /**
     * @return void
     */
    public function upgrade5000031Step1()
    {
        $this->createAgentTable();
    }

    /**
     * @param int $previousVersion
     * @param array<string, mixed> $stateChanges
     *
     * @return void
     */
    public function postUpgrade($previousVersion, array &$stateChanges)
    {
        // A forum that came through the XenForo 1 to 2 upgrade has a legacy_addon_id, so XenForo
        // renames the legacy row and runs the UPGRADE steps - install() and postInstall() never
        // execute, and nothing has ever written the bot list file. Seeding here is what makes
        // that path work; on an XF2 to XF2 upgrade the file is already present and this returns
        // immediately. The redundant second load it causes on a takeover is one cache rebuild,
        // which is cheaper than making the two paths differ again.
        $this->seedBots();

        $this->loadBots();

        $this->randomizeFetchCron();
        $this->randomizeSendCron();

        // remove knownbots@hampel.io email addresses when upgrading to v6
        if ($previousVersion < 6000030)
        {
            $this->removeKnownBotsEmail();
        }

        // AbstractSetup::enqueuePostUpgradeCleanUp() arrived in XenForo 2.3; on 2.2 there is
        // nothing to call and no equivalent, so those installs simply keep the files a release
        // dropped - which is what they did before 2.3 existed
        if (\XF::$versionId >= 2030000)
        {
            $this->enqueuePostUpgradeCleanUp();
        }
    }

    // ################################ UNINSTALL ##################

	/**
	 * @param array<string, mixed> $stepParams
	 *
	 * @return null|\XF\AddOn\StepResult
	 */
	public function uninstall(array $stepParams = [])
	{
        $fs = $this->app->fs();
        if ($fs->has(self::BOTPATH))
        {
            $fs->delete(self::BOTPATH);
        }

        // remove code cache files
        foreach (['maps', 'bots', 'complex', 'generic', 'ignored', 'browsers'] as $type)
        {
            $path = "code-cache://known_bots/{$type}.php";
            if ($fs->has($path))
            {
                $fs->delete($path);
            }
        }

        $fs->deleteDir("code-cache://known_bots");

        $this->schemaManager()->dropTable('xf_knownbots_agent');

        return null;
    }

    // ################################ Helpers ##################

    /**
     * @return void
     */
    protected function createAgentTable()
    {
        $this->schemaManager()->createTable('xf_knownbots_agent', function (Create $table) {
            $table->addColumn('user_agent', 'varbinary', 512)->primaryKey();
            $table->addColumn('robot_key', 'varchar', 25)->nullable();
            $table->addColumn('last_updated', 'int')->setDefault(0);
            $table->addColumn('sent', 'bool')->setDefault(0);

            $table->addKey('last_updated');
        });
    }

    /**
     * Put the bundled bot list where the add-on reads it, if nothing is there yet.
     *
     * Idempotent, and deliberately so: an install and an upgrade both call it, and a forum that
     * already holds a list keeps it. Extracted from postInstall() in 2026-10 after an XF1
     * takeover was found to leave the list empty - see postUpgrade().
     */
    /**
     * @return void
     */
    protected function seedBots()
    {
        $fs = $this->app->fs();
        if ($fs->has(self::BOTPATH))
        {
            return;
        }

        $sourceFile = sprintf("%s/knownbots.json", $this->addOn->getAddOnDirectory());

        if (file_exists($sourceFile))
        {
            File::copyFileToAbstractedPath($sourceFile, self::BOTPATH);

            $this->loadBots();
        }
        else // we may be installing from _output rather than from the zip archive, so fetch the latest bots directly
        {
            $this->getApi()->fetchBots(true);
        }
    }

    /**
     * @return void
     */
    protected function loadBots()
    {
        if ($this->app->fs()->has(self::BOTPATH))
        {
            $fetcher = $this->getApi();
            $fetcher->updateBots($fetcher->loadBots());
        }
        else
        {
            // Silence here is what hid the XF1 takeover defect for three releases: no file, no
            // bots, no error, and a forum that quietly detects nothing until the fetch cron runs
            \XF::logError("Known Bots: no bot list to load - detection will not work until the fetch cron runs");
        }
    }

    /**
     * @return void
     */
    protected function randomizeFetchCron()
    {
        // randomize cron run time
        $cron = $this->app()->find('XF:CronEntry', 'hampelKnownBotsFetchBots');
        if ($cron)
        {
            $hours = rand(0, 23);
            $minutes = rand(0, 59);

            $rules = $cron->run_rules;
            $rules['hours'] = [$hours];
            $rules['minutes'] = [$minutes];
            $cron->run_rules = $rules;
            // a per-site value, not the add-on's definition: in development mode the save would
            // otherwise write _output/ into the installed add-on, and the next upgrade would then
            // sync from that partial copy and delete the cron entry it lacks
            $cron->getBehavior('XF:DevOutputWritable')->setOption('write_dev_output', false);
            $cron->save();
        }
    }

    /**
     * @return void
     */
    protected function randomizeSendCron()
    {
        // randomize cron run time
        $cron = $this->app()->find('XF:CronEntry', 'hampelKnownBotsUserAgents');
        if ($cron)
        {
            $hours = rand(0, 23);
            $minutes = rand(0, 59);

            $rules = $cron->run_rules;
            $rules['hours'] = [$hours];
            $rules['minutes'] = [$minutes];
            $cron->run_rules = $rules;
            // a per-site value, not the add-on's definition: in development mode the save would
            // otherwise write _output/ into the installed add-on, and the next upgrade would then
            // sync from that partial copy and delete the cron entry it lacks
            $cron->getBehavior('XF:DevOutputWritable')->setOption('write_dev_output', false);
            $cron->save();
        }
    }

    /**
     * @return void
     */
    protected function removeKnownBotsEmail()
    {
        $emailOption = \XF::options()->knownbotsEmailUserAgents;

        if (isset($emailOption['email']) && !empty($emailOption['email']))
        {
            $addresses = array_map('trim', explode(',', $emailOption['email']));

            $initialCount = count($addresses);
            foreach ($addresses as $key => $address)
            {
                if ($address == 'knownbots@hampel.io')
                {
                    unset($addresses[$key]);
                }
            }

            if (count($addresses) < $initialCount)
            {
                if (count($addresses) == 0)
                {
                    $emailOption['enabled'] = 0;
                    $emailOption['email'] = '';
                }
                else
                {
                    // just take the first email address remaining in the list
                    $emailOption['email'] = array_shift($addresses);
                }
                \XF::repository('XF:Option')->updateOption('knownbotsEmailUserAgents', $emailOption);
            }
        }
    }

    /**
     * @return Api
     */
    protected function getApi()
    {
        return $this->app['knownbots.api'];
    }
}