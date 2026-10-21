<?php namespace Hampel\KnownBots\Repository;

use Hampel\KnownBots\Entity\Agent as AgentEntity;
use XF\Mvc\Entity\AbstractCollection;
use XF\Mvc\Entity\Finder;
use XF\Mvc\Entity\Repository;

class Agent extends Repository
{
    /**
     * @param string $userAgent
     * @param string|null $robot_key null leaves a stored row's key as it is
     * @param bool $touch whether to move a stored row's date on to today
     * @return 0|1|2 0 skipped, 1 inserted, 2 updated
     */
    public function addUserAgent($userAgent, $robot_key, $touch = true)
    {
        // stop if we have invalid UTF-8 characters
        if (mb_convert_encoding($userAgent, 'UTF-8', 'UTF-8') != $userAgent) return 0;

        $userAgent = trim(substr($userAgent, 0, 512));

        // stop if we have a zero length user agent after trimming
        if (strlen($userAgent) == 0) return 0;

        $agent = $this->db()->fetchRow("
            SELECT * FROM xf_knownbots_agent WHERE user_agent = ?
        ", [$userAgent]);

        $midnight = mktime(0, 0, 0);

        if ($agent)
        {
            $robot_key = $robot_key ?? $agent['robot_key'];

            if ($agent['robot_key'] != $robot_key || ($touch && $agent['last_updated'] < $midnight))
            {
                $this->db()->query("
                 UPDATE xf_knownbots_agent 
                 SET robot_key = ?,
                     last_updated = ?
                 WHERE user_agent = ?
                ", [$robot_key, $midnight, $userAgent]);

                return 2;
            }

            return 0;
        }

        $this->db()->query("
            INSERT IGNORE INTO xf_knownbots_agent (user_agent, robot_key, last_updated)
            VALUES (?, ?, ?)
        ", [$userAgent, $robot_key, $midnight]);

        return 1;
    }

    /**
     * @param string $userAgent
     * @return void
     */
    public function deleteUserAgent($userAgent)
    {
        $this->db()->query("
            DELETE FROM xf_knownbots_agent
            WHERE user_agent = ?
        ", [$userAgent]);
    }

    /**
     * @return list<string>
     */
    public function getUserAgentsForSending()
    {
        return $this->agentFinder()
            ->where('sent', 0)
            ->order('last_updated', 'DESC')
            ->fetch()
            ->pluckNamed('user_agent');
    }

    /**
     * @return AbstractCollection<\XF\Mvc\Entity\Entity> each one an Agent; core's
     *     Finder::order() is documented as a plain Finder, which loses the entity type
     */
    public function getUserAgentsForDisplay()
    {
        return $this
            ->agentFinder()
            ->whereOr(['robot_key', '!=', null], ['sent', '=', 0])
            ->order('last_updated', 'DESC')
            ->fetch(100);
    }

    /**
     * @param bool $onlyNull only the agents no bot has been identified for
     * @return AbstractCollection<\XF\Mvc\Entity\Entity> each one an Agent; core's
     *     Finder::order() is documented as a plain Finder, which loses the entity type
     */
    public function getUserAgentsForReprocessing($onlyNull = true)
    {
        $query = $this->agentFinder();
        if ($onlyNull)
        {
            $query->where('robot_key', '=', null);
        }
        return $query->order('last_updated', 'DESC')->fetch();
    }

    /**
     * @return int the number of rows marked
     */
    public function markUserAgentsSent()
    {
        $query = $this->db()->query("
            UPDATE xf_knownbots_agent
            SET sent = 1
            WHERE sent = 0
        ");

        return $query->rowsAffected();
    }

    /**
     * @param int|numeric-string $days
     * @return int the number of rows deleted
     */
    public function purgeUserAgents($days)
    {
        $cutoff = \XF::$time - ($days * 60 * 60 * 24);

        $query = $this->db()->query("
            DELETE FROM xf_knownbots_agent
            WHERE last_updated < ?
        ", [$cutoff]);

        return $query->rowsAffected();
    }

    /**
     * @return int the number of rows deleted
     */
    public function clearAllUserAgents()
    {
        return $this->db()->emptyTable('xf_knownbots_agent');
    }

    /**
     * @return Finder<AgentEntity>
     */
    protected function agentFinder()
    {
        return $this->finder('Hampel\KnownBots:Agent');
    }
}