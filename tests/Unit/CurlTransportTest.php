<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Client;
use Qasimha\Config;
use Qasimha\Exception\AuthenticationException;
use Qasimha\Exception\ConnectionException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Http\CurlTransport;
use Qasimha\Http\TransportRequest;

/** Runs the curl transport against PHP's built-in web server. */
final class CurlTransportTest extends TestCase
{
    /** @var resource|null */
    private static $process;
    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('proc_open') || !function_exists('curl_init')) {
            self::markTestSkipped('proc_open and curl are needed');
        }
        $port = random_int(20000, 40000);
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../Support/server.php'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            self::markTestSkipped('could not start the built-in server');
        }
        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }
        self::$process = $process;
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        self::markTestSkipped('the built-in server did not come up');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$process !== null) {
            proc_terminate(self::$process);
            proc_close(self::$process);
            self::$process = null;
        }
    }

    public function testSendsHeadersAndBodyAndReadsTheResponse(): void
    {
        $transport = new CurlTransport();
        $response = $transport->send(new TransportRequest(
            'POST',
            self::$baseUrl . '/echo?a=1&b=%2B966',
            ['X-Api-Key' => 'sk_test_abc', 'Content-Type' => 'application/json; charset=utf-8', 'Accept-Language' => 'ar'],
            '{"name":"سماعات"}',
            5000
        ));

        self::assertSame(200, $response->statusCode);
        self::assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        self::assertMatchesRegularExpression('/^srv-[0-9a-f]{8}$/', (string) $response->header('X-Request-Id'));
        $echo = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($echo);
        self::assertSame('POST', $echo['method']);
        self::assertSame(['a' => '1', 'b' => '+966'], $echo['query']);
        self::assertSame('{"name":"سماعات"}', $echo['body']);
        self::assertSame('sk_test_abc', $echo['headers']['x-api-key']);
        self::assertSame('ar', $echo['headers']['accept-language']);
        self::assertSame('application/json; charset=utf-8', $echo['headers']['content-type']);
        self::assertArrayNotHasKey('expect', $echo['headers']);
    }

    public function testBodilessPostSendsContentLengthZero(): void
    {
        $response = (new CurlTransport())->send(new TransportRequest('POST', self::$baseUrl . '/echo', [], null, 5000));
        $echo = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($echo);
        self::assertSame('POST', $echo['method']);
        self::assertSame('0', (string) ($echo['headers']['content-length'] ?? ''));
        self::assertArrayNotHasKey('content-type', $echo['headers']);
    }

    public function testRedirectsAreNotFollowed(): void
    {
        $response = (new CurlTransport())->send(new TransportRequest('GET', self::$baseUrl . '/redirect', [], null, 5000));
        self::assertSame(302, $response->statusCode);
        self::assertSame('/echo', $response->header('Location'));
    }

    public function testTimeoutIsAConnectionError(): void
    {
        try {
            (new CurlTransport())->send(new TransportRequest('GET', self::$baseUrl . '/slow', [], null, 300));
            self::fail('expected ConnectionException');
        } catch (ConnectionException $exception) {
            self::assertSame(CURLE_OPERATION_TIMEOUTED, $exception->curlErrorNumber);
        }
    }

    public function testRefusedConnectionIsAConnectionError(): void
    {
        $this->expectException(ConnectionException::class);
        (new CurlTransport())->send(new TransportRequest('GET', 'http://127.0.0.1:9/', [], null, 2000));
    }

    public function testStatusAndEmptyBodiesComeThroughIntact(): void
    {
        $transport = new CurlTransport();
        self::assertSame(429, $transport->send(new TransportRequest('GET', self::$baseUrl . '/status/429', [], null, 5000))->statusCode);
        $unauthorised = $transport->send(new TransportRequest('GET', self::$baseUrl . '/empty401', [], null, 5000));
        self::assertSame(401, $unauthorised->statusCode);
        self::assertSame('', $unauthorised->body);
        self::assertSame('ApiKey realm="merchant-api"', $unauthorised->header('WWW-Authenticate'));
    }

    public function testTheClientRunsEndToEndOverCurl(): void
    {
        $client = new Client(Config::fromApiKey('sk_test_curl', [
            'baseUrl' => self::$baseUrl,
            'userAgentSuffix' => 'opencart/4.0',
            'sleeper' => static function (int $milliseconds): void {
            },
        ]));

        $counts = $client->orders()->counts();
        self::assertSame(3, $counts->all);
        self::assertSame('u-counts', $counts->requestId);

        $session = $client->checkout()->createSession([
            'orderReferenceId' => 'CURL-1',
            'totalAmount' => 250.00,
            'items' => [['referenceId' => 'SKU-AR', 'name' => 'سماعات لاسلكية', 'type' => 'physical', 'quantity' => 1, 'unitPrice' => 250.00, 'totalAmount' => 250.00]],
            'consumer' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'phoneNumber' => '+966512349999'],
            'shippingAddress' => ['line1' => 'King Fahd Rd', 'city' => 'Riyadh', 'countryCode' => 'SA'],
        ]);
        self::assertSame('ord-curl-1', $session->orderId);
        self::assertSame('https://checkout.example/pay/ord-curl-1', $session->paymentUrl);
        $echo = $session->raw['echo'];
        self::assertSame('sk_test_curl', $echo['headers']['x-api-key']);
        self::assertStringEndsWith(' opencart/4.0', $echo['headers']['user-agent']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $echo['headers']['idempotency-key']);
        self::assertSame('سماعات لاسلكية', $echo['body']['items'][0]['name']);
        self::assertSame(250.0, $echo['body']['totalAmount']);

        $contract = $client->orders()->contract('ord-curl-1');
        self::assertSame('%PDF-1.4 fake', $contract->bytes);
        self::assertSame('application/pdf', $contract->contentType);
        self::assertSame('contract.pdf', $contract->fileName);

        try {
            $client->orders()->contract('missing');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame('u-404', $exception->requestId);
        }

        try {
            $client->orders()->get('unauthorised');
            self::fail('expected AuthenticationException');
        } catch (AuthenticationException $exception) {
            self::assertSame(401, $exception->httpStatus);
            self::assertNull($exception->errorCode);
            self::assertNull($exception->envelope);
        }
    }
}
