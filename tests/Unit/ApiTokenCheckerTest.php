<?php namespace Tests\Unit;

use Hampel\KnownBots\Exception\CustomerException;
use Hampel\KnownBots\Exception\RequestException;
use Hampel\KnownBots\Exception\ServerException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use Hampel\KnownBots\SubContainer\Api;
use Hampel\KnownBots\SubContainer\Log;
use Hampel\KnownBots\Service\ApiTokenChecker;
use Tests\TestCase;

/**
 * Checking the API token, with an optional revalidation when the token is refused.
 */
class ApiTokenCheckerTest extends TestCase
{
    /** @var \Mockery\MockInterface */
    private $api;

    protected function setUp() : void
    {
        parent::setUp();

        $this->fakesErrors();
        $this->fakesSimpleCache();

        $this->mock('knownbots.log', Log::class, function ($mock)
        {
            $mock->shouldIgnoreMissing();
        });

        $this->api = $this->mock('knownbots.api', Api::class);
    }

    public function test_returns_the_domain_the_token_belongs_to() : void
    {
        $this->api->expects('checkApiToken')->with('old-token')->once()->andReturns(['domain' => 'www.example.com']);
        $this->api->expects('validate')->never();

        $this->assertSame('www.example.com', $this->checker()->checkToken());
    }

    public function test_returns_an_empty_domain_when_none_is_reported() : void
    {
        $this->api->expects('checkApiToken')->once()->andReturns([]);

        $this->assertSame('', $this->checker()->checkToken());
    }

    public function test_a_401_is_final_unless_asked_to_revalidate() : void
    {
        $this->api->expects('checkApiToken')->once()->andThrow($this->unauthorized());
        $this->api->expects('validate')->never();
        $this->api->expects('updateApiToken')->never();

        $this->assertFalse($this->checker()->checkToken(false));
        $this->assertExceptionLogged(UnauthorizedException::class, 1);
    }

    public function test_revalidates_stores_the_new_token_and_rechecks_when_asked() : void
    {
        $this->api->expects('checkApiToken')->with('old-token')->once()->andThrow($this->unauthorized());
        $this->api->expects('validate')->with('licence-token')->once()->andReturns('new-token');
        $this->api->expects('updateApiToken')->with('new-token')->once();
        $this->api->expects('checkApiToken')->with('new-token')->once()->andReturns(['domain' => 'www.example.com']);

        $this->assertSame('www.example.com', $this->checker()->checkToken(true));
        $this->assertNoExceptionsLogged();
    }

    public function test_an_unavailable_api_fails_the_check_without_writing_the_error_log() : void
    {
        $this->api->expects('checkApiToken')->once()->andThrow(new ServerException('checking API token', 'Service Unavailable', 503));
        $this->api->expects('validate')->never();

        $checker = $this->checker();

        $this->assertFalse($checker->checkToken(true));
        $this->assertNotEmpty($checker->getError());
        $this->assertNoExceptionsLogged();
    }

    public function test_an_unreachable_host_is_reported_as_unavailable_not_as_a_refusal() : void
    {
        $this->api->expects('checkApiToken')->once()->andThrow(new RequestException('checking API token', 'cURL error 6: Could not resolve host: api.knownbots.test'));
        $this->api->expects('validate')->never();

        $checker = $this->checker();

        $this->assertFalse($checker->checkToken(true));
        $this->assertTrue($checker->apiWasUnavailable());
        $this->assertNoExceptionsLogged();
    }

    public function test_any_other_failure_is_written_to_the_error_log() : void
    {
        $this->api->expects('checkApiToken')->once()->andThrow(new CustomerException('checking API token', 'Forbidden', 403));

        $this->assertFalse($this->checker()->checkToken(true));
        $this->assertExceptionLogged(CustomerException::class, 1);
    }

    // ------------------------------------------------------------------

    private function checker() : ApiTokenChecker
    {
        $checker = $this->app()->service(ApiTokenChecker::class);
        $checker->setApiToken('old-token');
        $checker->setValidationToken('licence-token');

        return $checker;
    }

    private function unauthorized() : UnauthorizedException
    {
        return new UnauthorizedException('checking API token', 'Unauthorized', 401);
    }
}
