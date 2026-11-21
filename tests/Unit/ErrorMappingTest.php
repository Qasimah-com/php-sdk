<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\ApiException;
use Qasimha\Exception\AuthenticationException;
use Qasimha\Exception\ConflictException;
use Qasimha\Exception\ConnectionException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\RateLimitException;
use Qasimha\Exception\ServerException;
use Qasimha\Exception\ValidationException;
use Qasimha\Tests\Support\SdkTestCase;

final class ErrorMappingTest extends SdkTestCase
{
    public function testEmptyBodyFourOhOne(): void
    {
        $this->http->raw(401, '', ['WWW-Authenticate' => 'ApiKey realm="merchant-api"', 'X-Request-Id' => 'r-401']);
        try {
            $this->client()->orders()->counts();
            self::fail('expected AuthenticationException');
        } catch (AuthenticationException $exception) {
            self::assertSame(401, $exception->httpStatus);
            self::assertNull($exception->errorCode);
            self::assertSame('r-401', $exception->requestId);
            self::assertSame([], $exception->errors);
            self::assertNull($exception->envelope);
            self::assertStringContainsString('revoked', $exception->getMessage());
            self::assertStringNotContainsString(self::API_KEY, $exception->getMessage());
        }
        self::assertCount(1, $this->http->requests, '401 is never retried');
    }

    public function testValidationErrorsPassFieldNamesThroughUnchanged(): void
    {
        $this->http->json(400, self::envelope('VALIDATION_ERROR', null, false, [
            ['field' => 'TotalAmount', 'message' => 'Must be greater than 0'],
            ['field' => 'Items[0].Quantity', 'message' => 'Must be at least 1'],
        ], 'u-400', 'Validation failed'));
        try {
            $this->client()->orders()->list();
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame(400, $exception->httpStatus);
            self::assertSame('VALIDATION_ERROR', $exception->errorCode);
            self::assertSame('Validation failed', $exception->getMessage());
            self::assertSame('TotalAmount', $exception->errors[0]->field);
            self::assertSame('Must be at least 1', $exception->fieldMessage('Items[0].Quantity'));
            self::assertSame('u-400', $exception->requestId);
            self::assertSame('VALIDATION_ERROR', $exception->envelope['code'] ?? null);
        }
    }

    /** @return iterable<string, array{0: int, 1: string, 2: class-string<QasimhaException>}> */
    public static function statuses(): iterable
    {
        yield '400 INVALID_STATUS' => [400, 'INVALID_STATUS', ValidationException::class];
        yield '400 AMOUNT_EXCEEDED' => [400, 'AMOUNT_EXCEEDED', ValidationException::class];
        yield '404' => [404, 'NOT_FOUND', NotFoundException::class];
        yield '409 MERCHANT_SUSPENDED' => [409, 'MERCHANT_SUSPENDED', ConflictException::class];
        yield '409 INVALID_STATE' => [409, 'INVALID_STATE', ConflictException::class];
        yield '422 other' => [422, 'UNPROCESSABLE', ApiException::class];
        yield '418' => [418, 'TEAPOT', ApiException::class];
        yield '500' => [500, 'INTERNAL_ERROR', ServerException::class];
        yield '501' => [501, 'NOT_IMPLEMENTED', ServerException::class];
    }

    /**
     * @dataProvider statuses
     * @param class-string<QasimhaException> $type
     */
    public function testStatusToExceptionType(int $status, string $code, string $type): void
    {
        $this->http->json($status, self::envelope($code, null, false, message: 'رسالة الخطأ'));
        try {
            $this->client(['maxRetries' => 0])->orders()->get('x');
            self::fail('expected ' . $type);
        } catch (QasimhaException $exception) {
            self::assertInstanceOf($type, $exception);
            self::assertSame($status, $exception->httpStatus);
            self::assertSame($code, $exception->errorCode);
            self::assertSame('رسالة الخطأ', $exception->getMessage());
            self::assertSame('req-0001', $exception->requestId);
        }
        self::assertCount(1, $this->http->requests);
    }

    public function testRateLimitCarriesRetryAfter(): void
    {
        $this->http->json(429, self::envelope('RATE_LIMITED', null, false), ['Retry-After' => '7']);
        try {
            $this->client(['maxRetries' => 0])->orders()->counts();
            self::fail('expected RateLimitException');
        } catch (RateLimitException $exception) {
            self::assertSame(7, $exception->retryAfter);
            self::assertSame(429, $exception->httpStatus);
        }

        $this->http->raw(429, '');
        try {
            $this->client(['maxRetries' => 0])->orders()->counts();
            self::fail('expected RateLimitException');
        } catch (RateLimitException $exception) {
            self::assertNull($exception->retryAfter);
        }
    }

    public function testRedirectsAndNonJsonBodiesAreApiErrors(): void
    {
        $this->http->raw(302, '', ['Location' => 'https://elsewhere.example/']);
        try {
            $this->client()->orders()->counts();
            self::fail('expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(302, $exception->httpStatus);
        }

        $this->http->raw(200, '<html>maintenance</html>', ['Content-Type' => 'text/html']);
        try {
            $this->client()->orders()->counts();
            self::fail('expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(200, $exception->httpStatus);
            self::assertStringContainsString('not JSON', $exception->getMessage());
        }

        $this->http->json(200, self::envelope('SUCCESS', 'not-an-object'));
        $this->expectException(ApiException::class);
        $this->client()->orders()->counts();
    }

    public function testTransportFailuresAreConnectionErrors(): void
    {
        $this->http->networkFailure('Could not resolve host');
        try {
            $this->client(['maxRetries' => 0])->orders()->counts();
            self::fail('expected ConnectionException');
        } catch (ConnectionException $exception) {
            self::assertSame('Could not resolve host', $exception->getMessage());
            self::assertNull($exception->httpStatus);
            self::assertNotNull($exception->getPrevious());
        }
    }
}
