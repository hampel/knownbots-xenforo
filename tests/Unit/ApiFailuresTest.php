<?php namespace Tests\Unit;

use Hampel\KnownBots\Api\Failures;
use Hampel\KnownBots\Exception\CustomerException;
use Hampel\KnownBots\Exception\KnownBotsException;
use Hampel\KnownBots\Exception\RequestException;
use Hampel\KnownBots\Exception\ResponseException;
use Hampel\KnownBots\Exception\ServerException;
use Hampel\KnownBots\Exception\UnauthorizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which API failures can pass on their own, and how long one may last before it is reported.
 *
 * A failure that cannot pass by itself - a refusal, a broken certificate, a response that is not
 * JSON - is reported at once. One that can - the API down, the host unreachable, DNS - is a
 * warning until its path has gone three days without a successful contact, and is reported
 * after that, because by then it is not passing.
 */
class ApiFailuresTest extends TestCase
{
    private const DAY = 86400;

    private const NOW = 1800000000;

    protected function setUp() : void
    {
        parent::setUp();

        $this->fakesSimpleCache();
        $this->setTestTime(self::NOW);
    }

    /**
     * Class and constructor arguments rather than instances: a data provider runs before
     * XenForo's autoloader is registered.
     *
     * @return array<string, array{class-string<KnownBotsException>, array{0: string, 1: string|null, 2?: int}, bool}>
     */
    public static function failures() : array
    {
        return [
            'a 503' => [ServerException::class, ['fetching bots', 'Service Unavailable', 503], true],
            'a 500' => [ServerException::class, ['fetching bots', 'Internal Server Error', 500], true],
            'a 429' => [CustomerException::class, ['fetching bots', 'Too Many Requests', 429], true],
            'connection refused' => [RequestException::class, ['fetching bots', 'cURL error 7: Failed to connect to api.knownbots.test port 443: Connection refused'], true],
            'timeout' => [RequestException::class, ['fetching bots', 'cURL error 28: Operation timed out after 30001 milliseconds'], true],
            'dns, trusted path' => [RequestException::class, ['fetching bots', 'cURL error 6: Could not resolve host: api.knownbots.test'], true],
            'dns, untrusted path' => [RequestException::class, ['fetching bots', 'The URL is not requestable (dns)'], true],
            'empty reply' => [RequestException::class, ['fetching bots', 'cURL error 52: Empty reply from server'], true],
            'connection reset' => [RequestException::class, ['fetching bots', 'cURL error 56: Recv failure: Connection reset by peer'], true],
            'a 404' => [CustomerException::class, ['fetching bots', 'Not Found', 404], false],
            'a 403' => [CustomerException::class, ['validating license token', 'Forbidden', 403], false],
            'a 401' => [UnauthorizedException::class, ['sending user agents', 'Unauthorized', 401], false],
            'certificate' => [RequestException::class, ['fetching bots', 'cURL error 60: SSL certificate problem: certificate has expired'], false],
            'tls handshake' => [RequestException::class, ['fetching bots', 'cURL error 35: OpenSSL SSL_connect: SSL_ERROR_SYSCALL'], false],
            'private address' => [RequestException::class, ['fetching bots', 'The URL is not requestable (local: 10.0.0.1)'], false],
            'unreadable download' => [RequestException::class, ['fetching bots', 'the downloaded payload could not be read'], false],
            'no error given' => [RequestException::class, ['fetching bots', null], false],
            'not json' => [ResponseException::class, ['fetching bots', 'the response was not JSON'], false],
        ];
    }

    /**
     * @param class-string<KnownBotsException> $class
     * @param array{0: string, 1: string|null, 2?: int} $args
     */
    #[DataProvider('failures')]
    public function test_a_failure_is_transient_only_when_it_can_pass_by_itself(string $class, array $args, bool $transient) : void
    {
        $e = $this->failure($class, $args);

        $this->assertSame($transient, $e->isTransient());
    }

    /**
     * @param class-string<KnownBotsException> $class
     * @param array{0: string, 1: string|null, 2?: int} $args
     */
    #[DataProvider('failures')]
    public function test_a_first_failure_is_reported_only_when_it_cannot_pass(string $class, array $args, bool $transient) : void
    {
        $e = $this->failure($class, $args);
        $failures = $this->failureRecord();
        $failures->failed(Failures::FETCH);

        $this->assertSame(!$transient, $failures->shouldReport($e, Failures::FETCH));
    }

    public function test_the_first_failure_starts_the_clock_and_later_ones_do_not_move_it() : void
    {
        $failures = $this->failureRecord();

        $failures->failed(Failures::FETCH);
        $this->setTestTime(self::NOW + self::DAY);
        $failures->failed(Failures::FETCH);

        $this->assertSame(self::NOW, $failures->since(Failures::FETCH));
    }

    public function test_a_transient_failure_is_reported_once_its_path_has_failed_for_three_days() : void
    {
        $failures = $this->failureRecord();
        $e = new ServerException('fetching bots', 'Service Unavailable', 503);

        $failures->failed(Failures::FETCH);

        $this->setTestTime(self::NOW + 3 * self::DAY - 1);
        $this->assertFalse($failures->shouldReport($e, Failures::FETCH));
        $this->assertSame('', $failures->note($e, Failures::FETCH));

        $this->setTestTime(self::NOW + 3 * self::DAY);
        $this->assertTrue($failures->shouldReport($e, Failures::FETCH));
        $this->assertSame('no successful contact with the API for 3 days: ', $failures->note($e, Failures::FETCH));
    }

    public function test_a_successful_contact_stops_the_clock() : void
    {
        $failures = $this->failureRecord();
        $e = new RequestException('fetching bots', 'cURL error 7: Connection refused');

        $failures->failed(Failures::FETCH);
        $this->setTestTime(self::NOW + 5 * self::DAY);
        $failures->succeeded(Failures::FETCH);

        $this->assertNull($failures->since(Failures::FETCH));
        $this->assertFalse($failures->shouldReport($e, Failures::FETCH));
    }

    public function test_fetching_and_sending_are_timed_separately() : void
    {
        $failures = $this->failureRecord();
        $e = new ServerException('sending user agents', 'Bad Gateway', 502);

        $failures->failed(Failures::FETCH);
        $this->setTestTime(self::NOW + 4 * self::DAY);
        $failures->failed(Failures::SEND);

        $this->assertTrue($failures->shouldReport($e, Failures::FETCH));
        $this->assertFalse($failures->shouldReport($e, Failures::SEND));
    }

    public function test_a_failure_that_cannot_pass_carries_no_note() : void
    {
        $failures = $this->failureRecord();
        $e = new CustomerException('fetching bots', 'Not Found', 404);

        $failures->failed(Failures::FETCH);
        $this->setTestTime(self::NOW + 10 * self::DAY);

        // it was reported from the first run, so how long it has lasted adds nothing
        $this->assertSame('', $failures->note($e, Failures::FETCH));
    }

    /**
     * @param class-string<KnownBotsException> $class
     * @param array{0: string, 1: string|null, 2?: int} $args
     */
    private function failure(string $class, array $args) : KnownBotsException
    {
        return new $class(...$args);
    }

    private function failureRecord() : Failures
    {
        return $this->app()->container('knownbots.cache')->failures();
    }
}
