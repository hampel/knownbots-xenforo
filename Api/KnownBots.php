<?php namespace Hampel\KnownBots\Api;

use Hampel\KnownBots\Exception\CustomerException;
use Hampel\KnownBots\Exception\RequestException;
use Hampel\KnownBots\Exception\ResponseException;
use Hampel\KnownBots\Exception\ServerException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use Hampel\KnownBots\SubContainer\Log;
use XF\Util\File;

class KnownBots
{
    /**
     * @var \XF\App
     */
    protected $app;

    /** @var string */
    protected $baseUrl;

    /** @var bool */
    protected $trustedUrl;

    /**
     * @param string $baseUrl
     * @param bool $trustedUrl use the trusted HTTP client, which can reach a local address
     */
    public function __construct(\XF\App $app, $baseUrl = 'https://knownbots.hampel.io/api', $trustedUrl = false)
    {
        $this->app = $app;
        $this->baseUrl = $baseUrl;
        $this->trustedUrl = $trustedUrl;
    }

    /**
     * Where this client is pointed - the production API, or whatever $config['knownBotsApi'] names.
     * known-bots:config prints it, so that "why is it not updating" can be answered without
     * reading config.php.
     *
     * @return string
     */
    public function getBaseUrl()
    {
        return $this->baseUrl;
    }

    /**
     * @param int $lastChecked when the definitions were last built, sent as If-Modified-Since
     * @param bool $force fetch without If-Modified-Since
     *
     * @return mixed the decoded payload, not yet validated, or null when it has not changed
     */
    public function fetch($lastChecked, $force = false)
    {
        $log = $this->getLogger();

        $options = [
            'headers' => [
                'Accept' => "application/json",
            ],
        ];

        $since = null;
        if (!$force)
        {
            $since = date('D, d M Y H:i:s', $lastChecked) . " GMT";
            $options['headers']['If-Modified-Since'] = $since;
        }

        $url = "{$this->baseUrl}/v3/bots";

        $log->info('Fetching updated bots', compact('since', 'url'));

        $destination = File::getNamedTempFile(sprintf("knownbots-%s.json", \XF::$time));

        if ($this->trustedUrl)
        {
            // only used when we set a manual API url, used to bypass checks so we can use localhost for testing
            $response = $this->app->http()->reader()->get($url, [], $destination, $options, $error);
        }
        else
        {
            // treat URLs as untrusted by default, will run through proxy server if configured
            $response = $this->app->http()->reader()->getUntrusted($url, [], $destination, $options, $error);
        }

        if(!$response)
        {
            // something went wrong with the HTTP request
            throw new RequestException('fetching bots', $error);
        }

        $status = $response->getStatusCode();
        $reason = $response->getReasonPhrase();

        if ($status == 200)
        {
            // we're all good
            $contents = file_get_contents($destination);
            if ($contents === false)
            {
                throw new RequestException('fetching bots', 'the downloaded payload could not be read');
            }

            return $this->decode('fetching bots', $contents);
        }
        elseif ($status == 304)
        {
            // not modified, no further action required
            $log->info('Bots not modified');
            return null;
        }
        elseif ($status >= 500)
        {
            // service unavailable or similar - hopefully a temporary error
            throw new ServerException('fetching bots', $reason, $status);
        }
        else
        {
            // some other more serious error - will log it and create error message for XF logs
            throw new CustomerException('fetching bots', $reason, $status);
        }
    }

    /**
     * @param string|null $validation_token
     * @param string $domain
     *
     * @return mixed the token the API issued, as decoded - normally a string, '' if it sent none
     */
    public function validate($validation_token, $domain)
    {
        $log = $this->getLogger();

        $options = [
            'json' => compact('validation_token', 'domain'),
            'headers' => [
                'Accept' => "application/json",
            ],
        ];

        $url = "{$this->baseUrl}/v3/validate-customer";

        $log->info('Validating token', compact('url'));

        if ($this->trustedUrl)
        {
            // only used when we set a manual API url, used to bypass checks so we can use localhost for testing
            $response = $this->app->http()->reader()->request('post', $url, [], null, $options, $error);
        }
        else
        {
            // treat URLs as untrusted by default, will run through proxy server if configured
            $response = $this->app->http()->reader()->requestUntrusted('post', $url, [], null, $options, $error);
        }

        if(!$response)
        {
            throw new RequestException('validating license token', $error);
        }

        $status = $response->getStatusCode();
        $reason = $response->getReasonPhrase();

        if ($status == 200)
        {
            // we're all good

            $body = $this->decode('validating license token', $response->getBody()->getContents());

            return is_array($body) ? ($body['token'] ?? '') : '';
        }
        elseif ($status >= 500)
        {
            // service unavailable or similar - hopefully a temporary error
            throw new ServerException('validating license token', $reason, $status);
        }
        else
        {
            // some other more serious error - will log it and create error message for XF logs
            throw new CustomerException('validating license token', $reason, $status);
        }
    }

    /**
     * @param string|null $api_token
     *
     * @return mixed the API's decoded response
     */
    public function checkApiToken($api_token)
    {
        $log = $this->getLogger();

        $options = [
            'headers' => [
                'Authorization' => "Bearer {$api_token}",
                'Accept' => "application/json",
            ],
        ];

        $url = "{$this->baseUrl}/v3/check-token";

        $log->info('Checking api token', compact('url'));

        if ($this->trustedUrl)
        {
            // only used when we set a manual API url, used to bypass checks so we can use localhost for testing
            $response = $this->app->http()->reader()->request('post', $url, [], null, $options, $error);
        }
        else
        {
            // treat URLs as untrusted by default, will run through proxy server if configured
            $response = $this->app->http()->reader()->requestUntrusted('post', $url, [], null, $options, $error);
        }

        if(!$response)
        {
            throw new RequestException('checking API token', $error);
        }

        $status = $response->getStatusCode();
        $reason = $response->getReasonPhrase();

        if ($status == 200)
        {
            // we're all good
            return $this->decode('checking API token', $response->getBody()->getContents());
        }
        elseif ($status >= 500)
        {
            // service unavailable or similar - hopefully a temporary error
            throw new ServerException('checking API token', $reason, $status);
        }
        elseif ($status == 401)
        {
            // unauthorized - special case of Customer Exception - we may want to re-authorise
            throw new UnauthorizedException('checking API token', $reason, $status);
        }
        else
        {
            // some other more serious error - will log it and create error message for XF logs
            throw new CustomerException('checking API token', $reason, $status);
        }
    }

    /**
     * @param string|null $api_token
     * @param array<string> $agents
     *
     * @return mixed the API's decoded response
     */
    public function sendUserAgents($api_token, array $agents)
    {
        $log = $this->getLogger();

        // remove any invalidly encoded strings
        foreach ($agents as $index => $agent)
        {
            $encoded = mb_convert_encoding($agent, 'UTF-8', 'UTF-8');
            if ($encoded != $agent)
            {
                unset($agents[$index]);
            }
        }

        // re-index: the gaps unset() leaves would make the agents encode as a JSON object, not a list
        $agents = array_values($agents);

        $options = [
            'json' => compact('agents'),
            'headers' => [
                'Authorization' => "Bearer {$api_token}",
                'Accept' => "application/json",
            ],
        ];

        $url = "{$this->baseUrl}/v3/user-agents";

        $log->info('Sending user agents', compact('url'));

        if ($this->trustedUrl)
        {
            // only used when we set a manual API url, used to bypass checks so we can use localhost for testing
            $response = $this->app->http()->reader()->request('post', $url, [], null, $options, $error);
        }
        else
        {
            // treat URLs as untrusted by default, will run through proxy server if configured
            $response = $this->app->http()->reader()->requestUntrusted('post', $url, [], null, $options, $error);
        }

        if(!$response)
        {
            throw new RequestException('sending user agents', $error);
        }

        $status = $response->getStatusCode();
        $reason = $response->getReasonPhrase();

        if ($status == 200)
        {
            // we're all good
            return $this->decode('sending user agents', $response->getBody()->getContents());
        }
        elseif ($status >= 500)
        {
            // service unavailable or similar - hopefully a temporary error
            throw new ServerException('sending user agents', $reason, $status);
        }
        elseif ($status == 401)
        {
            // unauthorized - special case of Customer Exception - we may want to re-authorise
            throw new UnauthorizedException('sending user agents', $reason, $status);
        }
        else
        {
            // some other more serious error - will log it and create error message for XF logs
            throw new CustomerException('sending user agents', $reason, $status);
        }
    }

    /**
     * A 200 whose body is not JSON is something answering in the API's place - a proxy, a captive
     * portal, a firewall page. It is an error, never an empty answer: read as one, fetching
     * reported "no updates" every day and nothing said otherwise.
     *
     * @param string $action
     * @param string $contents
     *
     * @return mixed the decoded body
     */
    protected function decode($action, $contents)
    {
        $decoded = json_decode($contents, true);

        if (json_last_error() !== JSON_ERROR_NONE)
        {
            // the body is not quoted: it is whatever answered, and may be a login page
            throw new ResponseException($action, 'the response was not JSON (' . json_last_error_msg() . ')');
        }

        return $decoded;
    }

    /**
     * @return Log
     */
    protected function getLogger()
    {
        return $this->app['knownbots.log'];
    }
}
