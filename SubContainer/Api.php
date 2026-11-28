<?php namespace Hampel\KnownBots\SubContainer;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Api\KnownBots;
use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Option\SendUserAgents;
use Hampel\KnownBots\Option\StoreUserAgents;
use Hampel\KnownBots\XF\Data\Robot;
use League\Flysystem\FilesystemInterface;
use XF\SubContainer\AbstractSubContainer;

/**
 * The bot payload the API publishes and isValid() enforces: version 3, a build time, and five
 * lists. maps and complex are keyed by needle and regex, bots by robot key, and ignored and
 * browsers are plain lists of regexes.
 *
 * @phpstan-type BotPayload array{
 *     version: int,
 *     built: int,
 *     maps: array<string, string>,
 *     bots: array<string, array<string, string|null>>,
 *     complex: array<string, string>,
 *     ignored: array<int, string>,
 *     browsers: array<int, string>
 * }
 */
class Api extends AbstractSubContainer
{
    /**
     * @return void
     */
    public function initialize()
    {
        $container = $this->container;

        $container['bots'] = function($c)
        {
            // $config['knownBotsApi'] points the client at another API server - typically a development one on a
            // local address - and switches to the trusted HTTP client, since the untrusted one refuses local
            // addresses. For development installs only; never set it in production.
            $customApi = $this->app->config('knownBotsApi');
            if ($customApi)
            {
                // dev mode over-ride
                return new KnownBots($this->app, $customApi, true);
            }

            // production version
            return new KnownBots($this->app);
        };

        $container['local'] = function($c)
        {
            return "internal-data://knownbots.json";
        };

        $container['domain'] = function($c)
        {
            // $config['knownBotsDomain'] replaces the domain sent for licence validation, so that a development
            // install can validate against the XenForo customer API using a licensed site's domain
            $domainOverride = $this->app->config('knownBotsDomain');
            return $domainOverride ?? $this->app->options()->boardUrl;
        };
    }

    /**
     * @return KnownBots
     */
    protected function api()
    {
        return $this->container['bots'];
    }

    /**
     * @return string
     */
    protected function local()
    {
        return $this->container['local'];
    }

    /**
     * The domain presented for licence validation: the board URL, or $config['knownBotsDomain'].
     * Public because known-bots:config reports it - validation failing against the wrong domain is
     * the usual reason a development install cannot get a token.
     *
     * @return string
     */
    public function domain()
    {
        return $this->container['domain'];
    }

    /**
     * The API base URL in use, for known-bots:config and known-bots:validate to report.
     *
     * @return string
     */
    public function getEndpoint()
    {
        return $this->api()->getBaseUrl();
    }

    /**
     * @param bool $force ignore last-checked and fetch whether or not the payload has changed
     * @param bool $reprocess re-run stored user agents against the new definitions
     *
     * @return BotPayload|false|null the stored payload, false on a payload that was
     *     refused, or null when the API had nothing newer
     */
    public function fetchBots($force = false, $reprocess = true)
    {
        $log = $this->getLogger();
        $lastChecked = $this->getCache()->getLastChecked();

        $bots = $this->contacting(Failures::FETCH, function () use ($lastChecked, $force)
        {
            return $this->api()->fetch($lastChecked, $force);
        });

        if ($bots === false)
        {
            // there was an error fetching bots
            return false;
        }

        if (empty($bots))
        {
            // there was no data returned
            return null;
        }

        // a JSON scalar ("ok", true, 123) gets past empty() above, and isValid() cannot take it
        if (!is_array($bots) || !$this->isValid($bots))
        {
            // the payload itself is not logged: a near miss is thousands of entries, and a
            // response body is where a value nobody decided to log ends up. Its shape is enough
            // to say why it was refused
            $log->error('Invalid bot data returned', [
                'type' => gettype($bots),
                'entries' => is_array($bots) ? count($bots) : null,
                'keys' => is_array($bots) ? implode(',', array_slice(array_keys($bots), 0, 10)) : null,
                'version' => is_array($bots) ? ($bots['version'] ?? null) : null,
            ]);
            \XF::logError("Known Bots: invalid bot data returned from api call");
            return false;
        }

        $this->storeBots($bots); // write to fs
        $this->updateBots($bots); // generate code cache

        if ($reprocess)
        {
            $this->reprocessUserAgents();
        }

        return $bots;
    }

    /**
     * @param string|null $validation_token
     *
     * @return mixed the API token the API issued, as it decoded it - normally a string
     */
    public function validate($validation_token)
    {
        return $this->api()->validate($validation_token, $this->domain());
    }

    /**
     * @param string|null $api_token
     *
     * @return mixed the API's decoded response
     */
    public function checkApiToken($api_token)
    {
        return $this->api()->checkApiToken($api_token);
    }

    /**
     * @param string|null $api_token
     * @param array<string> $agents
     *
     * @return mixed the API's decoded response
     */
    public function sendUserAgents($api_token, array $agents)
    {
        return $this->contacting(Failures::SEND, function () use ($api_token, $agents)
        {
            return $this->api()->sendUserAgents($api_token, $agents);
        });
    }

    /**
     * Runs one call to the API and records the outcome against its path, so that a failure which
     * may pass can be told from one that is lasting. Any answer counts as contact, a 304 included;
     * what the answer contained is the caller's to judge.
     *
     * @template T
     * @param string $path Failures::FETCH or Failures::SEND
     * @param callable(): T $call
     *
     * @return T
     */
    protected function contacting($path, callable $call)
    {
        $failures = $this->getCache()->failures();

        try
        {
            $result = $call();
        }
        catch (KnownBotsException $e)
        {
            $failures->failed($path);
            throw $e;
        }

        $failures->succeeded($path);

        return $result;
    }

    /**
     * @param mixed $api_token as validate() returned it
     *
     * @return void
     */
    public function updateApiToken($api_token)
    {
        $this->getLogger()->info("Saving new API token in options");

        $option = SendUserAgents::get();
        $option['api_token'] = $api_token;
        SendUserAgents::set($option);
    }

    /**
     * @param BotPayload $bots a payload isValid() has accepted
     *
     * @return bool
     */
    public function storeBots(array $bots)
    {
        return $this->fs()->put($this->local(), json_encode($bots, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    /**
     * @param BotPayload|array{} $bots a payload isValid() has accepted, or []
     *
     * @return void
     */
    public function updateBots(array $bots)
    {
        if (empty($bots)) return;

        $cache = $this->getCache();

        $cache->rebuildBotCache($bots);
        $cache->setLastChecked($bots['built']);

        $this->getLogger()->debug('Bots updated', [
            'built' => $bots['built'],
            'maps' => count($bots['maps']),
            'bots' => count($bots['bots']),
            'complex' => count($bots['complex']),
            'ignored' => count($bots['ignored']),
            'browsers' => count($bots['browsers']),
        ]);
    }

    /**
     * @return BotPayload|array{} the payload on disk, or [] if there is not a valid one
     */
    public function loadBots()
    {
        $contents = $this->fs()->read($this->local());
        if ($contents === false)
        {
            return [];
        }

        $bots = json_decode($contents, true);

        // a corrupt or empty file decodes to null or a scalar, which isValid() cannot take
        return is_array($bots) && $this->isValid($bots) ? $bots : [];
    }

    /**
     * @return bool
     */
    public function removeBots()
    {
        return $this->fs()->delete($this->local());
    }

    /**
     * @param array<mixed> $bots a decoded payload, not yet trusted
     *
     * @return bool
     * @phpstan-assert-if-true BotPayload $bots
     */
    protected function isValid(array $bots)
    {
        $test = isset($bots['version']) &&
            is_int($bots['version']) &&
            $bots['version'] == 3 &&
            isset($bots['built']) &&
            isset($bots['maps']) &&
            isset($bots['bots']) &&
            isset($bots['complex']) &&
            isset($bots['ignored']) &&
            isset($bots['browsers']) &&
            is_int($bots['built']) &&
            is_array($bots['maps']) &&
            is_array($bots['bots']) &&
            is_array($bots['complex']) &&
            is_array($bots['ignored']) &&
            is_array($bots['browsers']);

        if ($test)
        {
            foreach ($bots['maps'] as $key => $value)
            {
                if (!is_string($key)) return false;
                if (!is_string($value)) return false;
            }
            foreach ($bots['bots'] as $key => $value)
            {
                if (!is_string($key)) return false;
                if (!is_array($value)) return false;
                foreach ($value as $k => $v)
                {
                    if (!is_string($k)) return false;
                    if (!is_string($v) && !is_null($v)) return false;
                }
            }
            foreach ($bots['complex'] as $key => $value)
            {
                if (!is_string($key)) return false;
                if (!is_string($value)) return false;
            }
            foreach ($bots['ignored'] as $key => $value)
            {
                if (!is_numeric($key)) return false;
                if (!is_string($value)) return false;
            }
            foreach ($bots['browsers'] as $key => $value)
            {
                if (!is_numeric($key)) return false;
                if (!is_string($value)) return false;
            }
        }

        return $test;
    }

    /**
     * @param bool $onlyNull reprocess only the agents not yet identified as a bot
     *
     * @return void
     */
    public function reprocessUserAgents($onlyNull = true)
    {
        if (StoreUserAgents::isEnabled())
        {
            $this->robots()->reprocessUserAgents($onlyNull);
        }
    }

    /**
     * @return Log
     */
    protected function getLogger()
    {
        return $this->parent['knownbots.log'];
    }

    /**
     * @return Cache
     */
    protected function getCache()
    {
        return $this->parent['knownbots.cache'];
    }

    /**
     * @return FilesystemInterface
     */
    protected function fs()
    {
        return $this->app->fs();
    }

    /**
     * @return Robot
     */
    protected function robots()
    {
        return $this->app->data('XF:Robot');
    }
}
