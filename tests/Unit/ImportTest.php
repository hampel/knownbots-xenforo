<?php namespace Tests\Unit;

use Hampel\KnownBots\Cli\Command\Import;
use Hampel\KnownBots\SubContainer\Cache;
use Hampel\KnownBots\SubContainer\Log;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

/**
 * known-bots:import reads one user agent per line. The definitions fall back to core's list and
 * the repository is mocked, so nothing is written to the agent table.
 */
class ImportTest extends TestCase
{
    /** @var string */
    private $file;

    protected function setUp() : void
    {
        parent::setUp();

        $this->setOption('knownbotsStoreUserAgents', ['enabled' => true, 'days' => 90]);

        $this->mock('knownbots.cache', Cache::class, function ($mock)
        {
            $mock->allows('loadBotData')->andReturns(null);
        });
        $this->mock('knownbots.log', Log::class, function ($mock)
        {
            $mock->shouldIgnoreMissing();
        });

        $this->file = tempnam(sys_get_temp_dir(), 'knownbots-import-');
    }

    protected function tearDown() : void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    public function test_a_blank_line_is_skipped_rather_than_ending_the_import() : void
    {
        // the loop once tested the trimmed line itself, so the first blank line ended the read and
        // every agent after it was dropped without a word
        file_put_contents($this->file, "baiduspider\n\n   \nbingbot\n");

        $this->mockRepository('Hampel\KnownBots:Agent', function ($mock)
        {
            $mock->expects('addUserAgent')->twice()->andReturns(0);
        });

        $tester = new CommandTester(new Import());

        $this->assertSame(Command::SUCCESS, $tester->execute(['file' => $this->file]));
        $this->assertStringContainsString('bingbot', $tester->getDisplay());
        $this->assertStringContainsString('Processed 2 user agents', $tester->getDisplay());
    }
}
