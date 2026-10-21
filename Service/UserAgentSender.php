<?php namespace Hampel\KnownBots\Service;

use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Log;
use XF\Service\AbstractService;

class UserAgentSender extends AbstractService
{
	/** @var array<string> */
	protected $agents = [];

    /** @var string */
    protected $error = '';

    /** @var mixed as the option holds it, or as validate() returned it */
    protected $api_token = null;

    /** @var string|null */
    protected $validation_token = null;

    /**
     * @param string|null $api_token
     *
     * @return void
     */
    public function setApiToken($api_token)
    {
        $this->api_token = $api_token;
    }

    /**
     * @param string|null $validation_token
     *
     * @return void
     */
    public function setValidationToken($validation_token)
    {
        $this->validation_token = $validation_token;
    }

	/**
	 * @param array<string> $agents
	 *
	 * @return void
	 */
	public function setUserAgents(array $agents)
	{
		$this->agents = $agents;
	}

	/**
	 * @return mixed the API's decoded response, or false if sending failed
	 */
	public function sendUserAgents()
	{
        $api = $this->getApi();
        $log = $this->getLogger();

        try
        {
            return $api->sendUserAgents($this->api_token, $this->agents);
        }
        catch (UnauthorizedException $e)
        {
            // if authorisation fails, just log it and try again - no need to report an exception
            $log->notice('Sending user agents: authorisation refused, revalidating', ['exception' => $e]);

            // we'll continue on from here and attempt to revalidate
        }
        catch (KnownBotsException $e)
        {
            // some other error - abort
            return $this->error($e);
        }

        try
        {
            $this->api_token = $api->validate($this->validation_token);
        }
        catch (KnownBotsException $e)
        {
            // validation failed - abort
            return $this->error($e);
        }

        $api->updateApiToken($this->api_token);

        try
        {
            return $api->sendUserAgents($this->api_token, $this->agents);
        }
        catch (KnownBotsException $e)
        {
            // second time around, all errors are failures, including unauthorized
            return $this->error($e);
        }
	}

    /**
     * @return string
     */
    public function getError()
    {
        return $this->error;
    }

    // -----------------------------------------------------------------

    /**
     * @return false
     */
    protected function error(\Throwable $e)
    {
        \XF::logException($e, false, 'Known Bots: ');
        $this->error = $e->getMessage();
        $this->getLogger()->error('Sending user agents failed', ['exception' => $e]);
        return false;
    }

    /**
     * @return Log
     */
    protected function getLogger()
    {
        return $this->app['knownbots.log'];
    }

    /**
     * @return Api
     */
    protected function getApi()
    {
        return $this->app['knownbots.api'];
    }
}
