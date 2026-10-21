<?php namespace Tests\Unit;

use Hampel\KnownBots\Cli\Command\ParseLogs;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

/**
 * known-bots:parse reads a web server access log. --agents lists the user agents without
 * detection, so nothing here reaches the definitions or the agent table.
 */
class ParseLogsTest extends TestCase
{
    /** @var string */
    private $file;

    protected function setUp() : void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'knownbots-parse-');
    }

    protected function tearDown() : void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    public function test_a_blank_line_is_skipped_rather_than_ending_the_parse() : void
    {
        // the loop once tested the trimmed line itself, so the first blank line ended the read and
        // every request after it went unexamined
        $line = '203.0.113.7 - - [21/Oct/2026:10:00:00 +1100] "GET /index.php HTTP/1.1" 200 512 "-" "%s"';
        file_put_contents($this->file, sprintf($line, 'AgentOne/1.0') . "\n\n" . sprintf($line, 'AgentTwo/2.0') . "\n");

        $tester = new CommandTester(new ParseLogs());

        $this->assertSame(Command::SUCCESS, $tester->execute(['file' => $this->file, '--agents' => true]));
        $this->assertStringContainsString('AgentOne/1.0', $tester->getDisplay());
        $this->assertStringContainsString('AgentTwo/2.0', $tester->getDisplay());
    }
}
