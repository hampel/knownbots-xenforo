<?php namespace Hampel\KnownBots\Cache;

interface CacheInterface
{
    /**
     * @param string $key
     * @return mixed the stored value, or null when there is none
     */
    public function getValue($key);

    /**
     * @param string $key
     * @return bool
     */
    public function keyExists($key);

    /**
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function setValue($key, $value);

    /**
     * @param string $key
     * @return void
     */
    public function deleteValue($key);
}
