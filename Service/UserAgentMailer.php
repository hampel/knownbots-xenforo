<?php namespace Hampel\KnownBots\Service;

use XF\Service\AbstractService;
use XF\Util\File;

class UserAgentMailer extends AbstractService
{
	/** @var string|null one address, or several separated by commas or semicolons */
	protected $toEmail;

	/** @var array<string> */
	protected $agents = [];

	/**
	 * @param string|null $email
	 * @return void
	 */
	public function setToEmail($email)
	{
		$this->toEmail = $email;
	}

	/**
	 * @param array<string> $agents
	 * @return void
	 */
	public function setUserAgents(array $agents)
	{
		$this->agents = $agents;
	}

	/**
	 * @return int the number of addresses the mail was sent to
	 */
	public function mailUserAgents()
	{
        $addresses = $this->getValidAddresses();
        if (!$addresses)
        {
            return 0;
        }

        $addOn = $this->app->finder('XF:AddOn')->whereId('Hampel/KnownBots')->fetchOne();
        $version = $addOn ? $addOn->version_string : '';
        $attachment = $this->createBotFile();

        // XenForo's mailer takes one recipient per message, so each address gets its own
        $sent = 0;
        foreach ($addresses as $address)
        {
            $mail = $this->app->mailer()->newMail();
            $mail->setTo($address);
            $mail->setContent(
                \XF::phrase('hampel_knownbots_email_subject', compact('version'))->render('raw'),
                \XF::phrase('hampel_knownbots_see_attachment')->render('raw')
            );
            // XenForo 2.3 builds mail with Symfony Mailer and exposes getEmailObject(); 2.2 uses
            // SwiftMailer and exposes getMessageObject(). Neither method exists on the other line
            if (\XF::$versionId >= 2030000)
            {
                $mail->getEmailObject()->attachFromPath($attachment, null, "text/plain");
            }
            else
            {
                $mail->getMessageObject()->attach(\Swift_Attachment::fromPath($attachment, "text/plain"));
            }

            if ($mail->send())
            {
                $sent++;
            }
        }

        return $sent;
	}

    /**
     * The address may be a list, separated by commas or semicolons. An entry that is not a valid
     * address is reported to the error log by name and skipped, rather than failing the whole send.
     *
     * @return list<string>
     */
    protected function getValidAddresses()
    {
        $validator = $this->app->validator(\XF\Validator\Email::class);

        $valid = [];
        foreach (preg_split('/[,;]/', (string) $this->toEmail) ?: [] as $address)
        {
            $address = trim($address);
            if ($address === '')
            {
                continue;
            }

            if ($validator->isValid($address))
            {
                $valid[$address] = $address;
            }
            else
            {
                \XF::logError("Known Bots: skipped invalid email address '{$address}' when emailing user agents");
            }
        }

        return array_values($valid);
    }

    /**
     * @return string the path of the temporary file
     */
    protected function createBotFile()
    {
        $botList = '';
        foreach ($this->agents as $bot)
        {
            $botList .= $bot . PHP_EOL;
        }

        $tmpFile = File::getNamedTempFile("knownbots-" . date("YmdHis") . ".txt");
        file_put_contents($tmpFile, $botList);

        return $tmpFile;
    }
}
