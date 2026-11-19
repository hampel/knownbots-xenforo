<?php namespace Hampel\KnownBots\Cli\Command;

use Hampel\KnownBots\Check\HealthCheck;
use Hampel\KnownBots\Cli\RendersReport;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Whether this forum can actually detect bots: the definitions are there and current, the code
 * cache detection reads was built from them, a known bot is recognised and a real browser is not,
 * the cron entries that keep all of it up to date exist, and the API credential works.
 *
 * The API token check is a send - it reaches the author's API with this forum's credential - and
 * it is the only proof that the credential works, so it runs by default. --unattended skips it,
 * for a deploy or cron gate nobody is watching; the checks that are facts about the configuration
 * still run. It deliberately does not revalidate on a refusal: revalidation writes a new token
 * into the options, and a command that reports on the configuration must not change it. Use
 * known-bots:check-token --revalidate for that.
 *
 * **The checks live in `Check\HealthCheck`, and this command only renders them**, because the
 * Admin API runs the same checks and reports their outcomes. Change a check there, not here.
 *
 * Exit code: 1 if any check failed, 0 otherwise - a warning does not fail, so a gate can rely on
 * it. --strict makes a warning exit 2, for a monitor that wants to hear of one; it changes nothing
 * else, so a monitor passes --unattended as well.
 */
class Validate extends AbstractCommand
{
	use RendersReport;

	/**
	 * @return void
	 */
	protected function configure()
	{
		$this
			->setName('known-bots:validate')
			->setDescription('Check that bot detection works: the definitions, the code cache, and the API token')
			->addOption('unattended', null, InputOption::VALUE_NONE,
				'Skip the API token check, which reaches the API - for a gate nobody is watching')
			->addOption('strict', null, InputOption::VALUE_NONE,
				'Exit 2 when there are warnings and no failures, instead of 0');
	}

	protected function errorLogPrefix(): string
	{
		return 'Known Bots: ';
	}

	protected function execute(InputInterface $input, OutputInterface $output)
	{
		$this->report = $output;
		$unattended = (bool) $input->getOption('unattended');
		$checks = new HealthCheck(\XF::app());

		$this->checkSection('Environment');
		$this->rows('environment', [$checks, 'environment']);

		// facts about the configuration: these report under --unattended too, so they stay above
		// the one check that reaches the API
		$this->checkSection('Bot definitions');
		$this->rows('definitions', [$checks, 'definitions']);

		$this->checkSection('Detection');
		$this->rows('detection', [$checks, 'detection']);

		$this->checkSection('Stored user agents');
		$this->rows('storage', [$checks, 'storage']);

		$this->checkSection('Cron');
		$this->rows('cron', [$checks, 'cron']);

		$this->checkSection('Email');
		$this->rows('email', [$checks, 'email']);

		$this->checkSection('API');
		$this->rows('api settings', [$checks, 'apiSettings']);

		if ($unattended)
		{
			$this->checkSkip('API token check', 'skipped - --unattended');
		}
		else
		{
			$this->rows('API token check', [$checks, 'apiToken']);
		}

		$this->report->writeln('');
		if ($this->checksFailed())
		{
			$this->report->writeln('<error>Validation failed - bot detection is not working as configured</error>');
		}
		else
		{
			$this->report->writeln($this->checksWarned() ? '<comment>Validated, with warnings</comment>' : '<info>Validated</info>');
		}

		return $this->checkExitCode((bool) $input->getOption('strict'));
	}

	/**
	 * Renders what one check returned, each row through the marker its outcome names. A check that
	 * throws is logged and printed as a failure under the label given here, by probe().
	 *
	 * @param string $label
	 * @param callable $check
	 *
	 * @return void
	 */
	protected function rows($label, callable $check)
	{
		foreach ((array) $this->probe($label, $check) AS $row)
		{
			list($outcome, $rowLabel, $detail) = $row;

			switch ($outcome)
			{
				case HealthCheck::OK: $this->checkOk($rowLabel, $detail); break;
				case HealthCheck::WARN: $this->checkWarn($rowLabel, $detail); break;
				case HealthCheck::FAIL: $this->checkFail($rowLabel, $detail); break;
				default: $this->checkSkip($rowLabel, $detail);
			}
		}
	}
}
