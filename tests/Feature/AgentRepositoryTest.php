<?php namespace Tests\Feature;

use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Hampel\KnownBots\Repository\Agent;
use Tests\TestCase;

/**
 * The agent repository's hand-written SQL, against the real xf_knownbots_agent table inside a
 * transaction that is rolled back. addUserAgent() runs on every unrecognised guest page view and
 * returns 0 skipped / 1 inserted / 2 updated, which callers branch on.
 *
 * clearAllUserAgents() is deliberately not tested here: it is a TRUNCATE, which commits
 * implicitly and would both escape the rollback and empty the real table. ClearUserAgentsTest
 * covers it over a mocked database.
 */
class AgentRepositoryTest extends TestCase
{
    use UsesDatabaseTransactions;

    private const TABLE = 'xf_knownbots_agent';

    private const DAY = 86400;

    protected function setUp() : void
    {
        parent::setUp();

        $db = $this->app()->db();
        $this->assertTrue($db->inTransaction(), 'Not inside a transaction - refusing to clear the table');
        $db->query('DELETE FROM ' . self::TABLE);
    }

    public function test_a_new_user_agent_is_inserted_and_dated_to_midnight() : void
    {
        // NOTE: addUserAgent() dates the row with mktime(0, 0, 0), which reads the system clock
        // rather than \XF::$time - so setTestTime() cannot move it and the expectation has to be
        // today's midnight. purgeUserAgents() does use \XF::$time; see AgentPurgeTest
        $this->assertSame(1, $this->repo()->addUserAgent('NewBot/1.0', 'newbot'));

        $this->assertDatabaseHas(self::TABLE, [
            'user_agent' => 'NewBot/1.0',
            'robot_key' => 'newbot',
            'last_updated' => mktime(0, 0, 0),
            'sent' => 0,
        ]);
    }

    public function test_seeing_the_same_agent_again_the_same_day_writes_nothing() : void
    {
        $this->repo()->addUserAgent('NewBot/1.0', 'newbot');

        $this->assertSame(0, $this->repo()->addUserAgent('NewBot/1.0', 'newbot'));

        $this->assertDatabaseCount(self::TABLE, 1);
    }

    public function test_an_agent_last_seen_on_an_earlier_day_is_touched_forward() : void
    {
        // seeded directly, since the repository dates its own writes from the system clock
        $this->app()->db()->insert(self::TABLE, [
            'user_agent' => 'NewBot/1.0',
            'robot_key' => 'newbot',
            'last_updated' => mktime(0, 0, 0) - 3 * self::DAY,
            'sent' => 0,
        ]);

        $this->assertSame(2, $this->repo()->addUserAgent('NewBot/1.0', 'newbot'));

        $this->assertDatabaseHas(self::TABLE, [
            'user_agent' => 'NewBot/1.0',
            'last_updated' => mktime(0, 0, 0),
        ]);
    }

    public function test_an_agent_that_is_now_recognised_gets_its_robot_key() : void
    {
        $this->repo()->addUserAgent('MysteryBot/1.0', null);
        $this->assertDatabaseHas(self::TABLE, ['user_agent' => 'MysteryBot/1.0', 'robot_key' => null]);

        $this->assertSame(2, $this->repo()->addUserAgent('MysteryBot/1.0', 'mystery'));
        $this->assertDatabaseHas(self::TABLE, ['user_agent' => 'MysteryBot/1.0', 'robot_key' => 'mystery']);
    }

    public function test_an_agent_is_not_stored_without_a_touch_when_it_is_unchanged() : void
    {
        $this->repo()->addUserAgent('NewBot/1.0', 'newbot');

        $this->assertSame(0, $this->repo()->addUserAgent('NewBot/1.0', 'newbot', false));
    }

    public function test_invalid_and_empty_user_agents_are_refused() : void
    {
        $this->assertSame(0, $this->repo()->addUserAgent("Bad\xC3\x28Bot", 'bad'), 'invalid UTF-8');
        $this->assertSame(0, $this->repo()->addUserAgent('   ', 'blank'), 'whitespace only');
        $this->assertSame(0, $this->repo()->addUserAgent('', 'empty'), 'empty');

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_an_overlong_user_agent_is_truncated_to_the_column_width() : void
    {
        $this->assertSame(1, $this->repo()->addUserAgent(str_repeat('a', 600), 'long'));

        $this->assertDatabaseHas(self::TABLE, ['user_agent' => str_repeat('a', 512)]);
    }

    public function test_marking_agents_sent_covers_only_the_unsent_ones() : void
    {
        $this->repo()->addUserAgent('BotOne/1.0', 'one');
        $this->repo()->addUserAgent('BotTwo/1.0', 'two');
        $sent = $this->repo()->getUserAgentsForSending();

        $this->assertSame(2, $this->repo()->markUserAgentsSent($sent));
        $this->assertDatabaseCount(self::TABLE, 2, ['sent' => 1]);

        $this->assertSame(0, $this->repo()->markUserAgentsSent($sent), 'nothing left to mark');
    }

    public function test_an_agent_stored_while_a_send_is_in_progress_stays_unsent() : void
    {
        $this->repo()->addUserAgent('BotOne/1.0', null);
        $sent = $this->repo()->getUserAgentsForSending();

        // stored after the list was read and before it was marked: it was never in the request
        $this->repo()->addUserAgent('ArrivedMidSend/1.0', null);

        $this->assertSame(1, $this->repo()->markUserAgentsSent($sent));
        $this->assertSame(['ArrivedMidSend/1.0'], $this->repo()->getUserAgentsForSending());
    }

    public function test_marking_agents_sent_works_past_one_batch() : void
    {
        $agents = [];
        for ($i = 0; $i < 1001; $i++)
        {
            $agents[] = "Agent{$i}/1.0";
            $this->repo()->addUserAgent("Agent{$i}/1.0", null);
        }

        $this->assertSame(1001, $this->repo()->markUserAgentsSent($agents));
        $this->assertSame([], $this->repo()->getUserAgentsForSending());
    }

    public function test_marking_no_agents_sent_marks_nothing() : void
    {
        $this->repo()->addUserAgent('BotOne/1.0', null);

        $this->assertSame(0, $this->repo()->markUserAgentsSent([]));
        $this->assertDatabaseCount(self::TABLE, 1, ['sent' => 0]);
    }

    public function test_only_unsent_agents_are_offered_for_sending() : void
    {
        $this->repo()->addUserAgent('BotOne/1.0', 'one');
        $this->repo()->markUserAgentsSent(['BotOne/1.0']);
        $this->repo()->addUserAgent('BotTwo/1.0', 'two');

        $this->assertSame(['BotTwo/1.0'], $this->repo()->getUserAgentsForSending());
    }

    public function test_deleting_an_agent_removes_only_that_row() : void
    {
        $this->repo()->addUserAgent('BotOne/1.0', 'one');
        $this->repo()->addUserAgent('BotTwo/1.0', 'two');

        $this->repo()->deleteUserAgent('BotOne/1.0');

        $this->assertDatabaseMissing(self::TABLE, ['user_agent' => 'BotOne/1.0']);
        $this->assertDatabaseHas(self::TABLE, ['user_agent' => 'BotTwo/1.0']);
    }

    public function test_the_display_list_shows_identified_bots_and_anything_not_yet_sent() : void
    {
        $this->repo()->addUserAgent('KnownBot/1.0', 'known');
        $this->repo()->markUserAgentsSent(['KnownBot/1.0']);  // sent, but identified
        $this->repo()->addUserAgent('UnknownAgent/1.0', null); // unidentified, unsent

        $agents = $this->repo()->getUserAgentsForDisplay()->pluckNamed('user_agent');

        $this->assertContains('KnownBot/1.0', $agents);
        $this->assertContains('UnknownAgent/1.0', $agents);
    }

    public function test_reprocessing_covers_unidentified_agents_by_default_and_all_on_request() : void
    {
        $this->repo()->addUserAgent('KnownBot/1.0', 'known');
        $this->repo()->addUserAgent('UnknownAgent/1.0', null);

        $this->assertSame(['UnknownAgent/1.0'], $this->repo()->getUserAgentsForReprocessing());
        $this->assertSame(['KnownBot/1.0', 'UnknownAgent/1.0'], $this->repo()->getUserAgentsForReprocessing(false));
    }

    public function test_reprocessing_batches_page_on_from_the_last_agent_of_the_one_before() : void
    {
        foreach (['Agent/1', 'Agent/2', 'Agent/3', 'Agent/4', 'Agent/5'] as $agent)
        {
            $this->repo()->addUserAgent($agent, null);
        }

        $this->assertSame(['Agent/1', 'Agent/2'], $this->repo()->getUserAgentsForReprocessing(true, null, 2));
        $this->assertSame(['Agent/3', 'Agent/4'], $this->repo()->getUserAgentsForReprocessing(true, 'Agent/2', 2));
        $this->assertSame(['Agent/5'], $this->repo()->getUserAgentsForReprocessing(true, 'Agent/4', 2));
        $this->assertSame([], $this->repo()->getUserAgentsForReprocessing(true, 'Agent/5', 2));
    }

    public function test_a_row_deleted_mid_run_does_not_shift_the_next_batch() : void
    {
        foreach (['Agent/1', 'Agent/2', 'Agent/3', 'Agent/4'] as $agent)
        {
            $this->repo()->addUserAgent($agent, null);
        }

        $first = $this->repo()->getUserAgentsForReprocessing(true, null, 2);
        $this->assertSame(['Agent/1', 'Agent/2'], $first);
        foreach ($first as $agent)
        {
            $this->repo()->deleteUserAgent($agent);
        }

        // an offset of 2 would now skip Agent/3 and Agent/4
        $this->assertSame(['Agent/3', 'Agent/4'], $this->repo()->getUserAgentsForReprocessing(true, 'Agent/2', 2));
    }

    // ------------------------------------------------------------------

    private function repo() : Agent
    {
        return $this->app()->repository(Agent::class);
    }
}
