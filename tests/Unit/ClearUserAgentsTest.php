<?php namespace Tests\Unit;

use Hampel\KnownBots\Repository\Agent;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;
use XF\Db\AbstractAdapter;
use XF\Mvc\Entity\Manager;

/**
 * clearAllUserAgents() empties the table with emptyTable(), which is a TRUNCATE unless the forum
 * configures otherwise, and a TRUNCATE reports no affected rows. So the count comes from the rows
 * there were, not from the statement.
 *
 * The database is mocked because the real statement cannot be tested here: a TRUNCATE commits
 * implicitly, so it would escape the test's rollback and empty the real table.
 */
class ClearUserAgentsTest extends TestCase
{
    public function test_clearing_reports_the_rows_there_were_although_truncate_reports_none() : void
    {
        $db = $this->double(AbstractAdapter::class);
        $db->shouldReceive('fetchOne')
            ->once()
            ->with('SELECT COUNT(*) FROM xf_knownbots_agent')
            ->andReturn('4');
        $db->shouldReceive('emptyTable')
            ->once()
            ->with('xf_knownbots_agent')
            ->andReturn(0);

        $this->assertSame(4, $this->repoOver($db)->clearAllUserAgents());
    }

    public function test_clearing_an_empty_table_reports_none() : void
    {
        $db = $this->double(AbstractAdapter::class);
        $db->shouldReceive('fetchOne')->once()->andReturn('0');
        $db->shouldReceive('emptyTable')->once()->with('xf_knownbots_agent')->andReturn(0);

        $this->assertSame(0, $this->repoOver($db)->clearAllUserAgents());
    }

    private function repoOver(AbstractAdapter $db) : Agent
    {
        $em = $this->double(Manager::class);
        $em->shouldReceive('getDb')->andReturn($db);

        return new Agent($em, 'Hampel\KnownBots:Agent');
    }

    /**
     * Mockery::mock() is not generic without Mockery's PHPStan extension, so this says what the
     * double is, as the test framework's own mock() does
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T&MockInterface
     */
    private function double(string $class) : MockInterface
    {
        /** @var T&MockInterface $double */
        $double = Mockery::mock($class);

        return $double;
    }
}
