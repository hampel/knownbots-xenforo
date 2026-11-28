<?php namespace Tests\Feature;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Cache\SimpleCache;
use Hampel\KnownBots\Cli\Command\CheckApiToken;
use Hampel\KnownBots\Cli\Command\FetchBots;
use Hampel\KnownBots\Cli\Command\TestBots;
use Hampel\KnownBots\Exception\CustomerException;
use Hampel\KnownBots\Exception\ServerException;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\SubContainer\Log;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

/**
 * The CLI commands, run against the booted application the way cmd.php runs them. Each one
 * duplicates a cron method or an admin action, so this covers the half that has no other caller.
 */
class ConsoleCommandTest extends TestCase
{
    /** @var \Mockery\MockInterface */
    private $cache;

    protected function setUp() : void
    {
        parent::setUp();

        // the fetch command asks the failure record whether to report; a fresh one has no failure
        $failures = new Failures(new SimpleCache($this->fakesSimpleCache()->getSet('Hampel/KnownBots')));
        $this->cache = $this->mock('knownbots.cache', Cache::class, function ($mock) use ($failures)
        {
            $mock->allows('failures')->andReturns($failures);
        });
        $this->mock('knownbots.log', Log::class, function ($mock)
        {
            $mock->shouldIgnoreMissing();
        });
    }

    public function test_the_bot_test_command_identifies_a_known_bot() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['baiduspider' => 'baidu']);
        $this->cache->allows('loadBotData')->with('bots')->andReturns(['baidu' => ['title' => 'Baidu', 'link' => 'http://example.com']]);
        $this->cache->allows('loadBotData')->andReturns([]);

        $tester = $this->runConsoleCommand(TestBots::class, ['agent' => 'Mozilla/5.0 (compatible; Baiduspider/2.0)']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Found robot: [baidu]', $tester->getDisplay());
        $this->assertStringContainsString('Baidu', $tester->getDisplay());
    }

    public function test_the_bot_test_command_reports_an_unknown_agent() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->andReturns([]);

        $tester = $this->runConsoleCommand(TestBots::class, ['agent' => 'definitely-not-a-browser/1.0']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Unknown user agent', $tester->getDisplay());
    }

    public function test_the_bot_test_command_reports_a_valid_browser() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->with('browsers')->andReturns([
            'Mozilla/\d\.\d', '\(X11; Linux x86_64\)', 'Firefox/[\d.]+',
        ]);
        $this->cache->allows('loadBotData')->andReturns([]);

        $tester = $this->runConsoleCommand(TestBots::class, ['agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0']);

        $this->assertStringContainsString('valid browser', $tester->getDisplay());
    }

    public function test_the_bot_test_command_reports_an_ignored_agent() : void
    {
        $this->cache->allows('loadBotData')->with('maps')->andReturns(['nomatch-xyz' => 'nomatch']);
        $this->cache->allows('loadBotData')->with('ignored')->andReturns(['^Java/\d']);
        $this->cache->allows('loadBotData')->andReturns([]);

        $tester = $this->runConsoleCommand(TestBots::class, ['agent' => 'Java/1.8.0_292']);

        $this->assertStringContainsString('ignored list', $tester->getDisplay());
    }

    public function test_the_fetch_command_fails_on_a_refused_payload_rather_than_counting_it() : void
    {
        // fetchBots() returns false when it refuses what the API sent; it is not a payload
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andReturns(false);
        });

        $tester = $this->runConsoleCommand(FetchBots::class);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('refused', $tester->getDisplay());
    }

    public function test_the_fetch_command_fails_on_an_unavailable_api_without_writing_the_error_log() : void
    {
        $this->fakesErrors();
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andThrow(new ServerException('fetching bots', 'Service Unavailable', 503));
        });

        $tester = $this->runConsoleCommand(FetchBots::class);

        // still a failure for whoever runs it, but transient: the fetch cron treats it the same
        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('503', $tester->getDisplay());
        $this->assertNoExceptionsLogged();
    }

    public function test_the_fetch_command_writes_any_other_failure_to_the_error_log() : void
    {
        $this->fakesErrors();
        $this->mock('knownbots.api', Api::class, function ($mock)
        {
            $mock->expects('fetchBots')->once()->andThrow(new CustomerException('fetching bots', 'Forbidden', 403));
        });

        $tester = $this->runConsoleCommand(FetchBots::class);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertExceptionLogged(CustomerException::class, 1);
    }

    public function test_the_token_check_command_refuses_when_the_api_is_not_configured() : void
    {
        $this->setOption('knownbotsSendUserAgents', ['enabled' => false, 'validation_token' => '', 'api_token' => '']);

        $tester = $this->runConsoleCommand(CheckApiToken::class);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('API is not configured', $tester->getDisplay());
    }

    public function test_the_token_check_command_reports_the_domain_a_valid_token_belongs_to() : void
    {
        $this->setOption('knownbotsSendUserAgents', [
            'enabled' => true, 'validation_token' => 'licence-token', 'api_token' => 'api-token',
        ]);
        $this->mockService('Hampel\KnownBots:ApiTokenChecker', function ($mock)
        {
            $mock->allows('setApiToken');
            $mock->allows('setValidationToken');
            $mock->expects('checkToken')->once()->andReturns('www.example.com');
        });

        $tester = $this->runConsoleCommand(CheckApiToken::class);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('valid for domain www.example.com', $tester->getDisplay());
    }
}
