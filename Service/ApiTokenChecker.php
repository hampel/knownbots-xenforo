<?php namespace Hampel\KnownBots\Service;

use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Log;
use XF\Service\AbstractService;

class ApiTokenChecker extends AbstractService
{
    /**
     * @var string|null
     */
    protected $error = null;

    /**
     * @var bool
     */
    protected $unavailable = false;

    /**
     * @var string|null
     */
    protected $api_token = null;

    /**
     * @var string|null
     */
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
	 * @param bool $revalidate on a 401, revalidate and try once more
	 *
	 * @return string|false the domain the token belongs to, or false on failure
	 */
	public function checkToken($revalidate = false)
	{
        $api = $this->getApi();
        $log = $this->getLogger();

        try
        {
            $response = $api->checkApiToken($this->api_token);
            return $response['domain'] ?? '';
        }
        catch (UnauthorizedException $e)
        {
            if (!$revalidate)
            {
                // we aren't going to try again, so just return this as an error
                return $this->error($e);
            }

            // if authorisation fails, just log it and try again - no need to report an exception
            $log->notice('Checking API token: authorisation refused, revalidating', ['exception' => $e]);

            // we will continue on from here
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
            $response = $api->checkApiToken($this->api_token);
            return $response['domain'] ?? '';
        }
        catch (KnownBotsException $e)
        {
            // second time around, all errors are failures, including unauthorized
            return $this->error($e);
        }
	}

    /**
     * @return string|null
     */
    public function getError()
    {
        return $this->error;
    }

    /**
     * Whether the check failed because the API answered with a server error, rather than
     * because it refused the token.
     *
     * @return bool
     */
    public function apiWasUnavailable()
    {
        return $this->unavailable;
    }

    // -------------------------------------------------------------

    /**
     * @return false
     */
    protected function error(\Throwable $e)
    {
        $this->error = $e->getMessage();

        if ($e instanceof KnownBotsException && $e->isTransient())
        {
            $this->unavailable = true;

            // the API down or the host unreachable says nothing about the token, and may pass.
            // A check is run by someone who reads its answer, so it never writes the error log for
            // one: a send that keeps failing does that, through Failures::SEND
            $this->getLogger()->warning('Checking API token: the API could not be reached', ['exception' => $e]);
            return false;
        }

        \XF::logException($e, false, 'Known Bots: ');
        $this->getLogger()->error('Checking API token failed', ['exception' => $e]);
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
