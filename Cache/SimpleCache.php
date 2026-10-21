<?php namespace Hampel\KnownBots\Cache;

use XF\SimpleCacheSet;

class SimpleCache implements CacheInterface
{
    /** @var SimpleCacheSet */
    protected $cache;

    public function __construct(SimpleCacheSet $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @param string $key
     *
     * @return mixed
     */
    public function getValue($key)
    {
        return $this->cache->getValue($key);
    }

    /**
     * @param string $key
     *
     * @return bool
     */
    public function keyExists($key)
    {
        return $this->cache->keyExists($key);
    }

    /**
     * @param string $key
     * @param mixed $value
     *
     * @return null XF's SimpleCacheSet returns nothing
     */
    public function setValue($key, $value)
    {
        return $this->cache->setValue($key, $value);
    }

    /**
     * @param string $key
     *
     * @return null XF's SimpleCacheSet returns nothing
     */
    public function deleteValue($key)
    {
        return $this->cache->deleteValue($key);
    }
}
