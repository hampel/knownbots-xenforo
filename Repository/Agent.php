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
     * Read as plain strings rather than entities: hydrating each one costs about 1 KB, and only
     * the user agent itself is wanted.
     *
     * @return list<string>
     */
    public function getUserAgentsForSending()
    {
        return $this->db()->fetchAllColumn("
            SELECT user_agent
            FROM xf_knownbots_agent
            WHERE sent = 0
            ORDER BY last_updated DESC
        ");
    }

    /**
     * @return AbstractCollection<AgentEntity>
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
     * One batch of stored user agents to reprocess, in primary key order, read as plain strings.
     *
     * Batched and not hydrated because a forum can hold hundreds of thousands of unidentified
     * agents, and fetching them all as entities exhausted a 512 MB memory limit. The caller passes
     * the last agent of one batch as $after for the next, so rows it deletes or promotes on the way
     * cannot shift a page boundary the way an offset would.
     *
     * @param bool $onlyNull only the agents no bot has been identified for
     * @param string|null $after the last user agent of the previous batch, or null for the first
     * @param int $limit
     * @return list<string>
     */
    public function getUserAgentsForReprocessing($onlyNull = true, $after = null, $limit = 1000)
    {
        $where = [];
        $params = [];

        if ($onlyNull)
        {
            $where[] = 'robot_key IS NULL';
        }
        if ($after !== null)
        {
            $where[] = 'user_agent > ?';
            $params[] = $after;
        }

        $limit = max(1, intval($limit));

        return $this->db()->fetchAllColumn("
            SELECT user_agent
            FROM xf_knownbots_agent
            " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
            ORDER BY user_agent
            LIMIT {$limit}
        ", $params);
    }

    /**
     * Mark the agents that were sent, and only those.
     *
     * An agent stored while the request was in flight is unsent too, and was not in it: marking
     * every unsent row would mark it sent and it would never go. So the list is the one read by
     * getUserAgentsForSending() before sending, marked by key in batches.
     *
     * @param array<string> $agents the agents that were sent
     *
     * @return int the number of rows marked
     */
    public function markUserAgentsSent(array $agents)
    {
        $db = $this->db();
        $rows = 0;

        foreach (array_chunk($agents, 1000) as $batch)
        {
            $query = $db->query("
                UPDATE xf_knownbots_agent
                SET sent = 1
                WHERE sent = 0
                  AND user_agent IN (" . $db->quote($batch) . ")
            ");

            $rows += $query->rowsAffected();
        }

        return $rows;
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
        // count first: emptyTable() is a TRUNCATE unless the forum configures otherwise, and a
        // TRUNCATE reports no affected rows, so its own count is always 0
        $db = $this->db();
        $rows = intval($db->fetchOne('SELECT COUNT(*) FROM xf_knownbots_agent'));

        $db->emptyTable('xf_knownbots_agent');

        return $rows;
    }

    /**
     * @return Finder<AgentEntity>
     */
    protected function agentFinder()
    {
        return $this->finder('Hampel\KnownBots:Agent');
    }
}