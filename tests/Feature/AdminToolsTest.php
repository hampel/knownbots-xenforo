<?php namespace Tests\Feature;

use Hampel\KnownBots\Repository\Agent;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\SubContainer\Log;
use Hampel\KnownBots\Exception\ServerException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use XF\Entity\User;
use XF\Mvc\Reply\AbstractReply;
use XF\Mvc\Reply\Message;

/**
 * The add-on's admin tools, reached the way an administrator reaches them - through the router,
 * so each action's own permission check runs. The four that change data - fetch, send, purge and
 * clear - only ask for confirmation when opened, and act on the form's POST, which carries the
 * CSRF token dispatch() sends.
 */
class AdminToolsTest extends TestCase
{
    // the BASE controller, not the add-on's own class: naming the extended class directly needs
    // XenForo to have built its XFCP proxy already, which only an earlier dispatch in the same
    // run does - and resolving this add-on's action through the base proves the extension applied
    private const CONTROLLER = 'XF:Tools';

    /** @var \Mockery\MockInterface */
    private $cache;

    protected function setUp() : void
    {
        parent::setUp();

        $this->cache = $this->mock('knownbots.cache', Cache::class);
        $this->mock('knownbots.log', Log::class, function ($mock)
        {
            $mock->shouldIgnoreMissing();
        });

        // every action asserts this permission itself, rather than in preDispatch(), so a
        // directly called action refuses without it just as a dispatched route does
        $this->asKnownBotsAdmin();
    }

    public function test_the_known_bots_list_renders_for_an_administrator_with_the_permission() : void
    {
        $this->withBotData();
        $this->cache->expects('getLastChecked')->once()->andReturns(1234567890);

        $reply = $this->dispatch('tools/hampel-knownbots-list', 'admin');

        $this->assertReplyIsView($reply);
        $this->assertReplyTemplate($reply, 'hampel_knownbots_list');
        $this->assertArrayHasKey('foo', $this->replyParam($reply, 'knownBots'));
        $this->assertSame(1234567890, $this->replyParam($reply, 'updated'));
    }

    #[DataProvider('permissionGatedRoutes')]
    public function test_an_administrator_without_the_permission_is_refused(string $route) : void
    {
        $this->actingAsMember(['is_admin' => true]);   // an administrator, but not this permission

        $this->assertReplyIsError($this->dispatch($route, 'admin'), 403, null, "{$route} should refuse");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function permissionGatedRoutes() : array
    {
        return [
            'list' => ['tools/hampel-knownbots-list'],
            'detect' => ['tools/hampel-knownbots-detect'],
            'new' => ['tools/hampel-knownbots-new'],
            'markdown' => ['tools/hampel-knownbots-md'],
            'fetch' => ['tools/hampel-knownbots-fetch'],
            'send' => ['tools/hampel-knownbots-send'],
            'purge' => ['tools/hampel-knownbots-purge'],
            'clear' => ['tools/hampel-knownbots-clear'],
        ];
    }

    /**
     * Each tool that changes data, and the call that does the change. A link to one used to act as
     * soon as it was opened, with no confirmation and no CSRF check.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function dataChangingTools() : array
    {
        return [
            'fetch' => ['tools/hampel-knownbots-fetch', 'api', 'fetchBots'],
            'send' => ['tools/hampel-knownbots-send', 'repository', 'getUserAgentsForSending'],
            'purge' => ['tools/hampel-knownbots-purge', 'repository', 'purgeUserAgents'],
            'clear' => ['tools/hampel-knownbots-clear', 'repository', 'clearAllUserAgents'],
        ];
    }

    #[DataProvider('dataChangingTools')]
    public function test_opening_a_tool_that_changes_data_only_asks_to_confirm(string $route, string $where, string $method) : void
    {
        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 90]);
        $this->expectsNoCall($where, $method);

        $reply = $this->dispatch($route, 'admin');

        $this->assertReplyIsView($reply);
        $this->assertReplyTemplate($reply, 'hampel_knownbots_confirm');
        $this->assertSame($route, $this->replyParam($reply, 'confirmRoute'));
    }

    #[DataProvider('dataChangingTools')]
    public function test_a_post_without_a_csrf_token_changes_nothing(string $route, string $where, string $method) : void
    {
        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 90]);
        $this->expectsNoCall($where, $method);

        $reply = $this->dispatchWithoutCsrfToken($route, 'admin', [], [], 'POST');

        $this->assertReplyIsError($reply, 400);
    }

    public function test_the_confirmation_page_renders_a_form_posting_back_to_the_tool() : void
    {
        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 90]);

        $reply = $this->dispatch('tools/hampel-knownbots-clear', 'admin');
        $html = $this->renderReply($reply);

        $this->assertNoTemplateErrors();
        $this->assertSee($html, 'method="post"', false);
        $this->assertSee($html, 'name="_xfToken"', false);
        $this->assertSee($html, 'tools/hampel-knownbots-clear', false);
        $this->assertSeeText($html, 'Clear all user agents');
    }

    public function test_the_bot_markdown_tool_renders() : void
    {
        $this->withBotData();
        $this->cache->expects('getLastChecked')->once()->andReturns(1234567890);

        $reply = $this->dispatch('tools/hampel-knownbots-md', 'admin');

        $this->assertReplyIsView($reply);
        $this->assertReplyTemplate($reply, 'hampel_knownbots_md');
        $this->assertArrayHasKey('foo', $this->replyParam($reply, 'bots'));
    }

    public function test_the_detect_tool_opens_with_nothing_detected() : void
    {

        $reply = $this->dispatch('tools/hampel-knownbots-detect', 'admin');

        $this->assertReplyIsView($reply);
        $this->assertReplyTemplate($reply, 'hampel_knownbots_detect');
        $this->assertSame('', $this->replyParam($reply, 'status'));
        $this->assertSame('', $this->replyParam($reply, 'useragent'));
    }

    public function test_the_detect_tool_reports_a_known_bot() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['baiduspider' => 'baidu']);
        $this->cache->allows('loadBotData')->with('bots')->andReturns(['baidu' => ['title' => 'Baidu', 'link' => 'http://www.baidu.com/search/spider.htm']]);
        $this->cache->allows('loadBotData')->andReturns([]);

        $reply = $this->detect('Mozilla/5.0 (compatible; Baiduspider/2.0)');

        $this->assertSame('bot', $this->replyParam($reply, 'status'));
        $this->assertSame('Baidu', $this->replyParam($reply, 'botInfo')['title']);
    }

    public function test_the_detect_tool_reports_a_real_browser() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->with('browsers')->andReturns([
            'Mozilla/\\d\\.\\d', '\\(X11; Linux x86_64\\)', 'Firefox/[\\d.]+',
        ]);
        $this->cache->allows('loadBotData')->andReturns([]);

        $reply = $this->detect('Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0');

        $this->assertSame('browser', $this->replyParam($reply, 'status'));
    }

    public function test_the_detect_tool_reports_an_ignored_agent() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->with('ignored')->andReturns(['^Java/\\d']);
        $this->cache->allows('loadBotData')->andReturns([]);

        $this->assertSame('ignored', $this->replyParam($this->detect('Java/1.8.0_292'), 'status'));
    }

    public function test_the_detect_tool_reports_an_agent_it_cannot_place() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->andReturns([]);

        $this->assertSame('unknown', $this->replyParam($this->detect('definitely-not-a-browser/1.0'), 'status'));
    }

    public function test_the_detect_tool_names_a_bot_it_has_no_details_for() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['mysterybot' => 'mystery']);
        $this->cache->allows('loadBotData')->andReturns([]);

        $reply = $this->detect('mysterybot/2.0');

        $this->assertSame('bot', $this->replyParam($reply, 'status'));
        $this->assertSame(['title' => 'mystery', 'link' => ''], $this->replyParam($reply, 'botInfo'));
    }

    public function test_fetching_bots_reports_what_the_api_returned() : void
    {
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andReturns([
                'maps' => ['a' => 'a', 'b' => 'b'],
                'bots' => ['a' => []],
                'browsers' => ['c' => 'c'],
            ]);
        });

        $reply = $this->post('tools/hampel-knownbots-fetch');

        $this->assertReplyIsMessage($reply);
    }

    public function test_fetching_bots_reports_nothing_new_rather_than_failing() : void
    {
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andReturns(null);
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-fetch'));
    }

    public function test_fetching_bots_reports_a_refused_payload_rather_than_counting_it() : void
    {
        // fetchBots() returns false when it refuses what the API sent; it is not a payload
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andReturns(false);
        });

        $reply = $this->post('tools/hampel-knownbots-fetch');

        $this->assertReplyIsMessage($reply);
        $this->assertStringContainsString('failed validation', (string) $reply->getMessage());
    }

    public function test_fetching_bots_reports_an_api_failure_as_a_message_rather_than_an_error() : void
    {
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andThrow(new ServerException('fetching bots', 'the api is down', 503));
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-fetch'));
    }

    public function test_clearing_user_agents_reports_the_row_count() : void
    {
        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('clearAllUserAgents')->once()->andReturns(7);
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-clear'));
    }

    public function test_purging_user_agents_reports_the_row_count() : void
    {
        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 90]);
        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('purgeUserAgents')->with(90)->once()->andReturns(3);
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-purge'));
    }

    public function test_purging_says_so_when_the_retention_period_is_zero() : void
    {
        // zero days means "never purge", which the options offer and the README documents. The
        // action used to return nothing at all here, leaving XenForo with no reply to render
        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 0]);
        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('purgeUserAgents')->never();
        });

        $reply = $this->post('tools/hampel-knownbots-purge');

        $this->assertInstanceOf(Message::class, $reply);
        $this->assertStringContainsString('not automatically purged', (string) $reply->getMessage());
    }

    public function test_sending_reports_when_there_is_nothing_to_send() : void
    {
        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('getUserAgentsForSending')->once()->andReturns([]);
            $mock->expects('markUserAgentsSent')->never();
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-send'));
    }

    public function test_sending_by_email_marks_the_agents_sent() : void
    {
        $this->fakesMail();
        $this->setOption('knownbotsEmailUserAgents', ['enabled' => true, 'email' => 'admin@example.com']);
        $this->setOption('knownbotsSendUserAgents', ['enabled' => false, 'validation_token' => '', 'api_token' => '']);
        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('getUserAgentsForSending')->once()->andReturns(['agent-one']);
            $mock->expects('markUserAgentsSent')->once()->with(['agent-one'])->andReturns(1);
        });

        $this->assertReplyIsMessage($this->post('tools/hampel-knownbots-send'));
        $this->assertMailSentTimes(1);
    }

    // ------------------------------------------------------------------

    private function post(string $route) : AbstractReply
    {
        return $this->dispatch($route, 'admin', [], [], 'POST');
    }

    private function expectsNoCall(string $where, string $method) : void
    {
        if ($where === 'api')
        {
            $this->mock('knownbots.api', Api::class, function ($mock) use ($method)
            {
                $mock->expects($method)->never();
            });

            return;
        }

        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock) use ($method)
        {
            $mock->expects($method)->never();
        });
    }

    private function detect(string $userAgent) : AbstractReply
    {
        return $this->callAction(self::CONTROLLER, 'HampelKnownBotsDetect', 'admin', ['useragent' => $userAgent]);
    }

    private function asKnownBotsAdmin() : User
    {
        $user = $this->actingAsMember(['is_admin' => true]);
        $this->setVisitorAdminPermissions($user, ['knownbots']);

        return $user;
    }

    private function withBotData() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['foo-agent' => 'foo']);
        $this->cache->allows('loadBotData')->with('bots')->andReturns(['foo' => ['title' => 'Foo', 'link' => 'http://example.com']]);
        $this->cache->allows('loadBotData')->andReturns(null);
    }
}
