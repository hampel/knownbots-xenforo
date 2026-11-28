<?php namespace Hampel\KnownBots\Cli\Command;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Log;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class FetchBots extends AbstractCommand
{
	/**
	 * @return void
	 */
	protected function configure()
	{
		$this
			->setName('known-bots:fetch')
			->setDescription('Fetch and update bots lists')
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                "Force update"
            );
	}

	protected function execute(InputInterface $input, OutputInterface $output)
	{
	    $force = $input->getOption('force');

        try
        {
            $bots = $this->getApi()->fetchBots($force);
        }
        catch (KnownBotsException $e)
        {
            // as in the fetch cron: a failure that may pass is a warning, not a server error log
            // entry on every run of a system cron while it lasts - until it has lasted three days
            $failures = \XF::app()->container('knownbots.cache')->failures();
            if ($failures->shouldReport($e, Failures::FETCH))
            {
                \XF::logException($e, false, 'Known Bots: ' . $failures->note($e, Failures::FETCH));
            }
            else
            {
                $this->getLog()->warning('Fetch new bots: the API could not be reached, the next run tries again', ['exception' => $e]);
            }

            $output->writeln($e->getMessage());
            return self::FAILURE;
        }

		if (is_null($bots))
        {
            $output->writeln("No updates available");
            return 0;
        }

        if ($bots === false)
        {
            // refused by SubContainer\Api::fetchBots(), which has already logged why
            $output->writeln("<error>The API sent bot data that failed validation and was refused; nothing was updated. The server error log has the details.</error>");
            return self::FAILURE;
        }

        $checked = $this->formatTime($bots['built']);

        $output->writeln("Loaded maps: " . count($bots['maps']));
        $output->writeln("Loaded bots: " . count($bots['bots']));
        $output->writeln("Loaded complex: " . count($bots['complex']));
        $output->writeln("Loaded ignored: " . count($bots['ignored']));
        $output->writeln("Loaded browsers: " . count($bots['browsers']));
        $output->writeln("knownbots.json build date: {$checked}");

		return self::SUCCESS;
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
     * @return Api
     */
    protected function getApi()
    {
        return \XF::app()->container('knownbots.api');
    }

    /**
     * @return Log
     */
    protected function getLog()
    {
        return \XF::app()->container('knownbots.log');
    }
}
