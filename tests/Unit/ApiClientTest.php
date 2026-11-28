<?php namespace Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Hampel\KnownBots\Api\KnownBots;
use Hampel\KnownBots\Exception\CustomerException;
use Hampel\KnownBots\Exception\RequestException;
use Hampel\KnownBots\Exception\ResponseException;
use Hampel\KnownBots\Exception\ServerException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use Hampel\KnownBots\SubContainer\Log;
use Tests\TestCase;

/**
 * The API client against faked HTTP responses.
 *
 * These drive the trusted request path. XenForo's untrusted reader resolves the host and refuses
 * local and unresolvable addresses before the HTTP client runs, so a faked response can never
 * answer it. The status handling and decoding covered here are shared by both paths; only the
 * reader method differs.
 */
class ApiClientTest extends TestCase
{
    private const BASE = 'https://api.knownbots.test/api';

    protected function setUp() : void
    {
        parent::setUp();

        $this->mock('knownbots.log', Log::class, function ($mock)
        {
            $mock->shouldIgnoreMissing();
        });
    }

    // fetch() ----------------------------------------------------------

    public function test_fetch_returns_the_decoded_payload_on_200() : void
    {
        $payload = ['version' => 3, 'built' => 1700000000, 'maps' => ['foobot' => 'foobot']];
        $this->fakesHttpByUrl([self::BASE . '/v3/bots' => new Response(200, [], json_encode($payload, JSON_THROW_ON_ERROR))]);

        $this->assertSame($payload, $this->client()->fetch(0, true));
    }

    public function test_fetch_returns_null_when_not_modified() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(304)]);

        $this->assertNull($this->client()->fetch(1700000000));
    }

    public function test_fetch_sends_if_modified_since_unless_forced() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(304)]);

        $this->client()->fetch(1700000000);
        $this->client()->fetch(1700000000, true);

        [$conditional, $forced] = $this->getHttpRequests();
        $this->assertSame(gmdate('D, d M Y H:i:s', 1700000000) . ' GMT', $conditional->getHeaderLine('If-Modified-Since'));
        $this->assertFalse($forced->hasHeader('If-Modified-Since'));
    }

    public function test_fetch_raises_a_server_exception_on_5xx() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(503)]);

        $this->assertSame(ServerException::class, $this->thrownBy(fn() => $this->client()->fetch(0, true)));
    }

    public function test_fetch_raises_a_customer_exception_on_4xx() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(404)]);

        $this->assertSame(CustomerException::class, $this->thrownBy(fn() => $this->client()->fetch(0, true)));
    }

    public function test_fetch_raises_a_request_exception_when_the_request_fails() : void
    {
        $this->fakesHttpByUrl([
            '*' => new ConnectException('connection refused', new Request('GET', self::BASE . '/v3/bots')),
        ]);

        $this->assertSame(RequestException::class, $this->thrownBy(fn() => $this->client()->fetch(0, true)));
    }

    public function test_fetch_raises_a_response_exception_when_a_200_is_not_json() : void
    {
        // a proxy or captive page answering for the API: until 6.3.3 this read as "no updates",
        // every day, for ever
        $this->fakesHttpByUrl(['*' => new Response(200, [], '<html><body>Please log in</body></html>')]);

        $this->assertSame(ResponseException::class, $this->thrownBy(fn() => $this->client()->fetch(0, true)));
    }

    public function test_fetch_raises_a_response_exception_on_an_empty_200() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(200, [], '')]);

        $this->assertSame(ResponseException::class, $this->thrownBy(fn() => $this->client()->fetch(0, true)));
    }

    public function test_the_other_calls_raise_a_response_exception_when_a_200_is_not_json() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(200, [], '<html></html>')]);

        $this->assertSame(ResponseException::class, $this->thrownBy(fn() => $this->client()->validate('t', 'd')));
        $this->assertSame(ResponseException::class, $this->thrownBy(fn() => $this->client()->checkApiToken('t')));
        $this->assertSame(ResponseException::class, $this->thrownBy(fn() => $this->client()->sendUserAgents('t', ['A/1.0'])));
    }

    // validate() -------------------------------------------------------

    public function test_validate_returns_the_issued_token_and_sends_the_licence_token_and_domain() : void
    {
        $this->fakesHttpByUrl([self::BASE . '/v3/validate-customer' => new Response(200, [], '{"token":"issued-token"}')]);

        $this->assertSame('issued-token', $this->client()->validate('licence-token', 'www.example.com'));

        [$request] = $this->getHttpRequests();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(
            ['validation_token' => 'licence-token', 'domain' => 'www.example.com'],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function test_validate_returns_an_empty_token_when_none_is_issued() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(200, [], '{}')]);

        $this->assertSame('', $this->client()->validate('licence-token', 'www.example.com'));
    }

    public function test_validate_raises_a_customer_exception_on_403() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(403)]);

        $this->assertSame(CustomerException::class, $this->thrownBy(fn() => $this->client()->validate('t', 'd')));
    }

    public function test_validate_raises_a_server_exception_on_5xx() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(500)]);

        $this->assertSame(ServerException::class, $this->thrownBy(fn() => $this->client()->validate('t', 'd')));
    }

    // checkApiToken() --------------------------------------------------

    public function test_check_api_token_returns_the_decoded_response_and_sends_a_bearer_token() : void
    {
        $this->fakesHttpByUrl([self::BASE . '/v3/check-token' => new Response(200, [], '{"domain":"www.example.com"}')]);

        $this->assertSame(['domain' => 'www.example.com'], $this->client()->checkApiToken('api-token'));

        [$request] = $this->getHttpRequests();
        $this->assertSame('Bearer api-token', $request->getHeaderLine('Authorization'));
    }

    public function test_check_api_token_raises_unauthorized_on_401() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(401)]);

        $this->assertSame(UnauthorizedException::class, $this->thrownBy(fn() => $this->client()->checkApiToken('t')));
    }

    public function test_check_api_token_reports_403_as_a_customer_error_not_unauthorized() : void
    {
        // only a 401 makes the callers revalidate, so a 403 must not be reported as one
        $this->fakesHttpByUrl(['*' => new Response(403)]);

        $this->assertSame(CustomerException::class, $this->thrownBy(fn() => $this->client()->checkApiToken('t')));
    }

    // sendUserAgents() -------------------------------------------------

    public function test_send_user_agents_returns_the_decoded_response() : void
    {
        $this->fakesHttpByUrl([self::BASE . '/v3/user-agents' => new Response(200, [], '{"received":2}')]);

        $this->assertSame(['received' => 2], $this->client()->sendUserAgents('api-token', ['A/1.0', 'B/2.0']));

        [$request] = $this->getHttpRequests();
        $this->assertSame('Bearer api-token', $request->getHeaderLine('Authorization'));
        $this->assertSame(['agents' => ['A/1.0', 'B/2.0']], json_decode((string) $request->getBody(), true));
    }

    public function test_send_user_agents_drops_invalidly_encoded_agents() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(200, [], '{}')]);

        $this->client()->sendUserAgents('api-token', ["Bad\xB1/1.0", 'Good/1.0']);

        [$request] = $this->getHttpRequests();

        // the invalid agent comes first: dropping it must not leave a gap in the keys, or the
        // agents would go out as a JSON object ({"1":...}) rather than a list
        $this->assertSame(['agents' => ['Good/1.0']], json_decode((string) $request->getBody(), true));
    }

    public function test_send_user_agents_raises_unauthorized_on_401() : void
    {
        $this->fakesHttpByUrl(['*' => new Response(401)]);

        $this->assertSame(
            UnauthorizedException::class,
            $this->thrownBy(fn() => $this->client()->sendUserAgents('t', ['A/1.0']))
        );
    }

    // ------------------------------------------------------------------

    private function client() : KnownBots
    {
        return new KnownBots($this->app(), self::BASE, true);
    }

    /**
     * The exact class thrown. expectException() accepts subclasses, and UnauthorizedException
     * extends CustomerException, so it cannot tell a 401 from a 403.
     */
    private function thrownBy(callable $call) : string
    {
        try
        {
            $call();
        }
        catch (\Throwable $e)
        {
            return get_class($e);
        }

        $this->fail('Expected an exception, none was thrown');
    }
}
