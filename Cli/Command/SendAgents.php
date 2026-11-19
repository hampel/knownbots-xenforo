<?php namespace Hampel\KnownBots\Cli\Command;

use Hampel\KnownBots\Option\EmailUserAgents;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\Repository\Agent;
use Hampel\KnownBots\Service\UserAgentMailer;
use Hampel\KnownBots\Service\UserAgentSender;
use Hampel\KnownBots\SubContainer\Log;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SendAgents extends AbstractCommand
{
	/**
	 * @return void
	 */
	protected function configure()
	{
		$this
			->setName('known-bots:send')
			->setDescription('Send user agents');
	}

	protected function execute(InputInterface $input, OutputInterface $output)
	{
        if (!StoreUserAgents::isEnabled())
        {
            // we're not storing user agents, so nothing to send - silently abort
            $this->log('notice', "Send Agents: storing user agents disabled - aborting", $output);
            return self::FAILURE;
        }

        if (!SendUserAgents::isEnabled() && !EmailUserAgents::isEnabled())
        {
            // we're not sending either, so abort
            $this->log('notice', "Send Agents: not configured to send via API or email - aborting", $output);
            return self::FAILURE;
        }

        $repo = self::getAgentRepo();

        $agents = $repo->getUserAgentsForSending();
        if (empty($agents))
        {
            $this->log('info', "Send Agents: no user agents to send", $output);
            return self::SUCCESS;
        }

        if (SendUserAgents::isEnabled())
        {
            $response = $this->sendApi($agents);

            if ($response === false)
            {
                $this->log('notice', "Send Agents: sending via API failed", $output);
                return self::FAILURE;
            }
        }

        if (EmailUserAgents::isEnabled())
        {
            $this->sendEmail($agents);
        }

        $rows = $repo->markUserAgentsSent($agents);

        // the console line and the log record differ on purpose: a reader wants the number in
        // the sentence, a log store wants it in a field it can sum
        $this->getLog()->info('Marked user agents sent', compact('rows'));
        $output->writeln("<info>Marked {$rows} user agents as sent</info>");
		return self::SUCCESS;
	}

    /**
     * @param array<string> $agents
     *
     * @return mixed the API's decoded response, or false if sending failed
     */
    public function sendApi(array $agents)
    {
        $sender = $this->getUserAgentSenderService();
        $sender->setApiToken(SendUserAgents::apiToken());
        $sender->setValidationToken(SendUserAgents::validationToken());
        $sender->setUserAgents($agents);

        $count = count($agents);
        $this->getLog()->info("Sending user agents via API", compact('count'));

        return $sender->sendUserAgents();
    }

    /**
     * @param array<string> $agents
     *
     * @return int how many e-mails were sent
     */
    public function sendEmail(array $agents)
    {
        $address = EmailUserAgents::getAddress();

        $mailer = $this->getUserAgentMailerService();
        $mailer->setToEmail($address);
        $mailer->setUserAgents($agents);

        $count = count($agents);
        $this->getLog()->info("Sending user agents via email", compact('count', 'address'));

        return $mailer->mailUserAgents();
    }


    /**
     * @param string $level a PSR-3 level, which is also the console style used
     * @param string $message
     *
     * @return void
     */
    protected function log($level, $message, OutputInterface $output)
    {
        $this->getLog()->log($level, $message);
        $output->writeln("<{$level}>{$message}</{$level}>");
    }

    /**
     * @return UserAgentSender
     */
    protected function getUserAgentSenderService()
    {
        return \XF::service(UserAgentSender::class);
    }

    /**
     * @return UserAgentMailer
     */
    protected function getUserAgentMailerService()
    {
        return \XF::service(UserAgentMailer::class);
    }

    /**
     * @return Log
     */
    protected function getLog()
    {
        return \XF::app()->container('knownbots.log');
    }

    /**
     * @return Agent
     */
    protected function getAgentRepo()
    {
        return \XF::repository(Agent::class);
    }
}