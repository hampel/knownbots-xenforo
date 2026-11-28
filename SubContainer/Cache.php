<?php namespace Hampel\KnownBots\SubContainer;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Cache\CodeCache;
use Hampel\KnownBots\Cache\SimpleCache;
use XF\SubContainer\AbstractSubContainer;

/**
 * @phpstan-import-type BotPayload from Api
 */
class Cache extends AbstractSubContainer
{
    /**
     * @return void
     */
    public function initialize()
    {
        $container = $this->container;

        $container['code.cache'] = function($c)
        {
            return new CodeCache($this->app->fs());
        };

        $container['simple.cache'] = function($c)
        {
            return new SimpleCache($this->app->simpleCache()->getSet('Hampel/KnownBots'));
        };
    }

    /**
     * @param int $timestamp
     *
     * @return void
     */
    public function setLastChecked($timestamp)
    {
        $this->simpleCache()->setValue('last-checked', $timestamp);
    }

    /**
     * @return int a timestamp, or 0 when the definitions have never been fetched
     */
    public function getLastChecked()
    {
        $last = $this->simpleCache()->getValue('last-checked');

        return $last ?? 0;
    }

    /**
     * @param string $type maps, bots, complex, ignored or browsers
     *
     * @return ($type is 'bots' ? array<string, array<string, string|null>>|null : ($type is 'ignored'|'browsers' ? array<int, string>|null : array<string, string>|null)) null when that part of the code cache is missing or empty
     */
    public function loadBotData($type)
    {
        return $this->codeCache()->getValue($type);
    }

    /**
     * @param BotPayload $bots a validated payload
     *
     * @return void
     */
    public function rebuildBotCache($bots)
    {
        $cache = $this->codeCache();

        $cache->setValue('maps', $bots['maps']);
        $cache->setValue('bots', $bots['bots']);
        $cache->setValue('complex', $bots['complex']);
        $cache->setValue('ignored', $bots['ignored']);
        $cache->setValue('browsers', $bots['browsers']);
    }

    /**
     * @return CodeCache
     */
    protected function codeCache()
    {
        return $this->container['code.cache'];
    }

    /**
     * When each path to the API started failing, kept beside last-checked.
     *
     * @return Failures
     */
    public function failures()
    {
        return new Failures($this->simpleCache());
    }

    /**
     * @return SimpleCache
     */
    protected function simpleCache()
    {
        return $this->container['simple.cache'];
    }
}
