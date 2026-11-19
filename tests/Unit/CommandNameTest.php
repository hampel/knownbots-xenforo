<?php namespace Tests\Unit;

use Hampel\KnownBots\Cli\Command\AbstractCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every CLI command's declared name, and the base class they all extend. The name is an identifier, not documentation: one that
 * carried its argument placeholder - 'known-bots:test {user-agent}' - ran only because Symfony
 * resolved the real name as an abbreviation of it, and would have stopped working as soon as
 * another command name shared that prefix.
 */
class CommandNameTest extends TestCase
{
    public function test_every_command_class_this_add_on_ships_can_be_loaded() : void
    {
        // XenForo loads every add-on's command classes just to list them, so one that cannot load
        // takes cmd.php down for the whole forum, not only for this add-on. That is what 6.1.1 did
        // on XenForo 2.2, where the base class its commands extended did not exist - and the forum
        // itself kept working, so nothing else would have caught it
        $classes = $this->assertConsoleCommandsLoad();

        // the abstract base they all extend is skipped, as XenForo's own runner skips it
        $this->assertCount(11, $classes);
    }

    /**
     * @param class-string<AbstractCommand> $class
     */
    #[DataProvider('commandClasses')]
    public function test_the_declared_name_is_a_plain_command_name(string $class, string $expected) : void
    {
        $name = (new $class())->getName();

        $this->assertSame($expected, $name);
        $this->assertDoesNotMatchRegularExpression('/[\s{}<>\[\]]/', $name, 'a name should carry no argument placeholder');
    }

    /**
     * @param class-string<AbstractCommand> $class
     */
    #[DataProvider('commandClasses')]
    public function test_the_command_extends_this_addons_own_base_class(string $class, string $expected) : void
    {
        // NOT XF\Cli\Command\AbstractCommand: that class and the status constants its commands
        // return are XenForo 2.3 only, and this add-on supports 2.2 as well. The add-on's own base
        // supplies both, so a command moved back onto XenForo's would break every 2.2 install.
        $this->assertInstanceOf(AbstractCommand::class, new $class());
    }

    /**
     * Command::run() is public, so a helper named run() on a command class silently overrides the
     * method Symfony calls to run it - and the command then does nothing, or something else.
     */
    /**
     * @param class-string<AbstractCommand> $class
     */
    #[DataProvider('commandClasses')]
    public function test_the_command_does_not_redefine_run(string $class, string $expected) : void
    {
        $declaring = (new \ReflectionMethod($class, 'run'))->getDeclaringClass()->getName();

        $this->assertSame(\Symfony\Component\Console\Command\Command::class, $declaring);
    }

    /**
     * @param class-string<AbstractCommand> $class
     */
    #[DataProvider('commandClasses')]
    public function test_the_status_constants_a_command_returns_resolve(string $class, string $expected) : void
    {
        $this->assertSame(0, $class::SUCCESS);
        $this->assertSame(1, $class::FAILURE);
        $this->assertSame(2, $class::INVALID);
    }

    /**
     * @return array<string, array{class-string<AbstractCommand>, string}>
     */
    public static function commandClasses() : array
    {
        return [
            'check-token' => ['Hampel\KnownBots\Cli\Command\CheckApiToken', 'known-bots:check-token'],
            'config' => ['Hampel\KnownBots\Cli\Command\Config', 'known-bots:config'],
            'email' => ['Hampel\KnownBots\Cli\Command\EmailAgents', 'known-bots:email'],
            'fetch' => ['Hampel\KnownBots\Cli\Command\FetchBots', 'known-bots:fetch'],
            'import' => ['Hampel\KnownBots\Cli\Command\Import', 'known-bots:import'],
            'load' => ['Hampel\KnownBots\Cli\Command\LoadBots', 'known-bots:load'],
            'parse' => ['Hampel\KnownBots\Cli\Command\ParseLogs', 'known-bots:parse'],
            'reprocess' => ['Hampel\KnownBots\Cli\Command\ReprocessUserAgents', 'known-bots:reprocess'],
            'send' => ['Hampel\KnownBots\Cli\Command\SendAgents', 'known-bots:send'],
            'test' => ['Hampel\KnownBots\Cli\Command\TestBots', 'known-bots:test'],
            'validate' => ['Hampel\KnownBots\Cli\Command\Validate', 'known-bots:validate'],
        ];
    }
}
