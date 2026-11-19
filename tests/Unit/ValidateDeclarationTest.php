<?php namespace Tests\Unit;

use Hampel\KnownBots\Check\HealthCheck;
use Hampel\KnownBots\Listener;
use Tests\TestCase;

/**
 * The checks the add-on declares to the Admin API. The declaration is a list of method names kept
 * beside the class it describes, so it goes stale silently: a check added to HealthCheck and not
 * declared runs at a shell and never over the API, and a declared method that has gone fails every
 * API call. None of this needs the Admin API installed, so the contract it enforces is asserted
 * here rather than borrowed from it.
 */
class ValidateDeclarationTest extends TestCase
{
    /** The checks that reach outside the forum or write, and so must not run over the API. */
    private const NOT_API_SAFE = ['apiToken'];

    public function test_it_declares_checks_for_this_add_on_only() : void
    {
        $validators = $this->validators();

        $this->assertSame(['Hampel/KnownBots'], array_keys($validators));
        $this->assertSame(HealthCheck::class, $validators['Hampel/KnownBots']['class']);
    }

    public function test_every_check_is_declared_and_every_declaration_is_a_check() : void
    {
        $this->assertEqualsCanonicalizing($this->checkMethods(), array_column($this->declared(), 'method'));
    }

    /**
     * The command is the other caller, and a check it does not render is one the API reports and
     * nobody at a shell sees. Read from the source because the calls are callables, not names.
     */
    public function test_the_validate_command_renders_every_check() : void
    {
        $source = $this->readFile(dirname(__DIR__, 2) . '/Cli/Command/Validate.php');

        foreach ($this->checkMethods() AS $method)
        {
            $this->assertStringContainsString("[\$checks, '{$method}']", $source, "known-bots:validate does not render {$method}()");
        }
    }

    /**
     * The Admin API refuses an id or a label outside these, and they are the only text it returns.
     * The label is counted in bytes, as the endpoint counts it.
     */
    public function test_every_declared_check_meets_the_admin_api_contract() : void
    {
        foreach ($this->declared() AS $id => $check)
        {
            $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,50}$/', (string) $id);
            $this->assertIsString($check['label']);
            $this->assertNotSame('', $check['label']);
            $this->assertLessThanOrEqual(100, strlen($check['label']), "label of {$id}");
        }
    }

    /**
     * The flag is what lets the endpoint run a check, so a check that sends or writes must not carry
     * it, and one that only reads should - or the API reports it skipped for no reason.
     */
    public function test_only_the_checks_that_read_and_nothing_more_are_api_safe() : void
    {
        foreach ($this->declared() AS $id => $check)
        {
            $this->assertSame(
                !in_array($check['method'], self::NOT_API_SAFE, true),
                $check['api'] ?? false,
                "{$id} is marked wrongly"
            );
        }
    }

    /**
     * The endpoint counts each row's outcome, so anything but a list of three strings with a known
     * outcome would count wrongly there and render wrongly at a shell. The API-safe checks run
     * against this forum, which they only read; the token check is covered with the API mocked, in
     * CommandsTest.
     */
    public function test_every_api_safe_check_returns_rows_of_outcome_label_and_detail() : void
    {
        $checks = new HealthCheck(\XF::app());
        $outcomes = [HealthCheck::OK, HealthCheck::WARN, HealthCheck::FAIL, HealthCheck::SKIP];

        foreach (array_diff($this->checkMethods(), self::NOT_API_SAFE) AS $method)
        {
            $rows = $checks->$method();

            $this->assertNotEmpty($rows, "{$method}() returned no rows");
            $this->assertTrue(array_is_list($rows), "{$method}() did not return a list");

            foreach ($rows AS $row)
            {
                $this->assertCount(3, $row, $method);
                $this->assertTrue(array_is_list($row), "{$method}() returned a keyed row");
                $this->assertContains($row[0], $outcomes, $method);
                $this->assertIsString($row[1], $method);
                $this->assertIsString($row[2], $method);
            }
        }
    }

    /**
     * Typed loosely on purpose: the declaration is what is under test, so nothing about it is
     * taken as given.
     *
     * @return array<string, array<string, mixed>>
     */
    private function validators() : array
    {
        $validators = [];
        Listener::adminApiValidate($validators);

        return $validators;
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    private function declared() : array
    {
        $checks = $this->validators()['Hampel/KnownBots']['checks'] ?? null;
        $this->assertIsArray($checks);

        return $checks;
    }

    /**
     * @return list<string> the public methods HealthCheck declares itself, constructor aside
     */
    private function checkMethods() : array
    {
        $methods = array_filter(
            (new \ReflectionClass(HealthCheck::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
            fn (\ReflectionMethod $m) => $m->class === HealthCheck::class && !$m->isConstructor()
        );

        return array_column($methods, 'name');
    }
}
