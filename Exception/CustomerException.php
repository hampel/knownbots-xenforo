<?php namespace Hampel\KnownBots\Exception;

class CustomerException extends KnownBotsException
{
    /** @var string */
    protected $type = 'Customer';

    /**
     * A 4xx is a refusal, which repeats until someone changes something - except a 429, which says
     * to come back later.
     *
     * @return bool
     */
    public function isTransient()
    {
        return $this->getCode() == 429;
    }
}
