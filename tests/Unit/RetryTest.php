<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\ConflictException;
use Qasimha\Exception\ConnectionException;
use Qasimha\Exception\ServerException;
use Qasimha\Exception\ValidationException;
use Qasimha\Http\Backoff;
use Qasimha\Tests\Support\SdkTestCase;

final class RetryTest extends SdkTestCase
{
    public function testRetriesGetsOnGatewayFailuresWithExponentialBackoff(): void
    {
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->json(502, self::envelope('BAD_GATEWAY', null, false));
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]));

        $counts = $this->client(['maxRetries' => 2])->orders()->counts();

        self::assertSame(1, $counts->all);
        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->sleeps);
        self::assertGreaterThanOrEqual(1000, $this->sleeps[0]);
        self::assertLessThanOrEqual(1250, $this->sleeps[0]);
        self::assertGreaterThanOrEqual(2000, $this->sleeps[1]);
        self::assertLessThanOrEqual(2250, $this->sleeps[1]);

        $attempts = array_map(static fn (array $log): mixed => $log[2]['attempt'], $this->logs);
        self::assertSame([1, 1, 2, 2, 3], $attempts);
        $retryLogs = array_values(array_filter($this->logs, static fn (array $log): bool => $log[1] === 'retrying request'));
        self::assertSame('warn', $retryLogs[0][0]);
        self::assertSame($this->sleeps[0], $retryLogs[0][2]['delayMs']);
    }

    public function testPutAndDeleteAreRetriedLikeGets(): void
    {
        $endpoints = $this->client(['maxRetries' => 2])->webhookEndpoints();

        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->json(200, self::envelope('WEBHOOK_UPDATED', ['id' => 'w', 'isActive' => false]));
        self::assertFalse($endpoints->update('w', ['isActive' => false])->isActive);
        self::assertCount(2, $this->http->requests);
        self::assertSame('PUT', $this->http->lastRequest()->method);
        self::assertFalse($this->http->lastRequest()->hasHeader('Idempotency-Key'));

        $this->http->json(502, self::envelope('BAD_GATEWAY', null, false));
        $this->http->json(200, self::envelope('WEBHOOK_DELETED', null));
        $endpoints->delete('w');
        self::assertCount(4, $this->http->requests);
        self::assertSame('DELETE', $this->http->lastRequest()->method);
        self::assertCount(2, $this->sleeps);
    }

    public function testBackoffIsCappedAtEightSeconds(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->http->json(504, self::envelope('TIMEOUT', null, false));
        }
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]));

        $this->client(['maxRetries' => 5])->orders()->counts();

        self::assertCount(5, $this->sleeps);
        self::assertGreaterThanOrEqual(8000, $this->sleeps[3]);
        self::assertLessThanOrEqual(8250, $this->sleeps[3]);
        self::assertLessThanOrEqual(8250, $this->sleeps[4]);
    }

    public function testRetryAfterIsHonouredAndCapped(): void
    {
        $this->http->json(429, self::envelope('RATE_LIMITED', null, false), ['Retry-After' => '2']);
        $this->http->json(429, self::envelope('RATE_LIMITED', null, false), ['Retry-After' => '100']);
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]));

        $this->client(['maxRetries' => 2])->orders()->counts();

        self::assertSame([2000, 30000], $this->sleeps);
    }

    public function testRetryAfterHttpDate(): void
    {
        $now = 1758790800;
        self::assertSame(90, Backoff::retryAfterSeconds(gmdate('D, d M Y H:i:s \G\M\T', $now + 90), $now));
        self::assertSame(0, Backoff::retryAfterSeconds(gmdate('D, d M Y H:i:s \G\M\T', $now - 5), $now));
        self::assertSame(12, Backoff::retryAfterSeconds(' 12 '));
        self::assertNull(Backoff::retryAfterSeconds('soon'));
        self::assertNull(Backoff::retryAfterSeconds(null));
        self::assertSame(30000, Backoff::delayMs(1, '45'));
    }

    public function testConnectionFailuresAreRetriedThenSurfaced(): void
    {
        $this->http->networkFailure();
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 2]));
        self::assertSame(2, $this->client()->orders()->counts()->all);
        self::assertCount(1, $this->sleeps);

        $this->http->networkFailure('one');
        $this->http->networkFailure('two');
        $this->http->networkFailure('three');
        try {
            $this->client(['maxRetries' => 2])->orders()->counts();
            self::fail('expected ConnectionException');
        } catch (ConnectionException $exception) {
            self::assertSame('three', $exception->getMessage());
        }
        self::assertCount(5, $this->http->requests, 'every attempt reached the transport');
        self::assertCount(3, $this->sleeps);
    }

    public function testFiveHundredAndOtherFourHundredsAreNeverRetried(): void
    {
        $this->http->json(500, self::envelope('INTERNAL_ERROR', null, false));
        try {
            $this->client()->checkout()->createSession(self::basket());
            self::fail('expected ServerException');
        } catch (ServerException $exception) {
            self::assertSame(500, $exception->httpStatus);
        }
        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);

        $this->http->json(400, self::envelope('INVALID_STATUS', null, false));
        $this->expectException(ValidationException::class);
        $this->client()->orders()->capture('o');
        self::assertCount(2, $this->http->requests);
    }

    public function testPostsRetryOnlyWithAnIdempotencyKey(): void
    {
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $this->client()->checkout()->createSession(self::basket());
        self::assertCount(2, $this->http->requests);
        self::assertSame(
            $this->http->requests[0]->header('Idempotency-Key'),
            $this->http->requests[1]->header('Idempotency-Key'),
            'the key is reused across attempts'
        );
        self::assertSame(
            $this->http->requests[0]->header('X-Correlation-Id'),
            $this->http->requests[1]->header('X-Correlation-Id')
        );

        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        try {
            $this->client()->checkout()->createSession(self::basket(), ['idempotencyKey' => false]);
            self::fail('expected ServerException');
        } catch (ServerException $exception) {
            self::assertSame(503, $exception->httpStatus);
        }
        self::assertCount(3, $this->http->requests, 'no retry without a key');
    }

    public function testRequestInProgressIsRetriedThenAConflict(): void
    {
        $this->http->json(409, self::envelope('REQUEST_IN_PROGRESS', null, false));
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $this->client()->checkout()->createSession(self::basket());
        self::assertCount(2, $this->http->requests);

        $this->http->json(409, self::envelope('REQUEST_IN_PROGRESS', null, false));
        $this->http->json(409, self::envelope('REQUEST_IN_PROGRESS', null, false));
        try {
            $this->client(['maxRetries' => 1])->checkout()->createSession(self::basket());
            self::fail('expected ConflictException');
        } catch (ConflictException $exception) {
            self::assertSame('REQUEST_IN_PROGRESS', $exception->errorCode);
        }
        self::assertCount(4, $this->http->requests);
    }

    public function testMaxRetriesZeroSendsOnce(): void
    {
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->expectException(ServerException::class);
        $this->client(['maxRetries' => 0])->orders()->counts();
    }
}
