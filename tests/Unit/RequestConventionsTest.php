<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Tests\Support\SdkTestCase;
use Qasimha\Util\Uuid;

final class RequestConventionsTest extends SdkTestCase
{
    public function testEveryGetCarriesTheStandardHeaders(): void
    {
        $client = $this->client(['language' => 'ar', 'userAgentSuffix' => 'woocommerce/1.2.0']);
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]));

        $client->orders()->counts();

        $request = $this->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame(self::SANDBOX_URL . '/api/v1/merchant/orders/counts', $request->url);
        self::assertSame(self::API_KEY, $request->header('X-Api-Key'));
        self::assertSame('application/json', $request->header('Accept'));
        self::assertSame('ar', $request->header('Accept-Language'));
        self::assertSame($client->config()->userAgent(), $request->header('User-Agent'));
        self::assertStringEndsWith(' woocommerce/1.2.0', (string) $request->header('User-Agent'));
        self::assertTrue(Uuid::isValid((string) $request->header('X-Correlation-Id')));
        self::assertFalse($request->hasHeader('Idempotency-Key'));
        self::assertFalse($request->hasHeader('Content-Type'));
        self::assertSame('', $request->body);
    }

    public function testEveryPostCarriesAnIdempotencyKeyAndJsonBody(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));

        $this->client()->checkout()->createSession(self::basket());

        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('application/json; charset=utf-8', $request->header('Content-Type'));
        self::assertTrue(Uuid::isValid((string) $request->header('Idempotency-Key')));
        self::assertNotSame($request->header('Idempotency-Key'), $request->header('X-Correlation-Id'));
        self::assertStringContainsString('"totalAmount":1302.1,', $request->body);
        self::assertStringContainsString('"taxAmount":173.1,', $request->body);
        self::assertStringNotContainsString('"1302.1"', $request->body);
        self::assertStringContainsString('"quantity":3', $request->body);
    }

    public function testCallerMayOverrideOrDisableTheIdempotencyKey(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));

        $client = $this->client();
        $client->checkout()->createSession(self::basket(), ['idempotencyKey' => 'order-42-attempt-1']);
        self::assertSame('order-42-attempt-1', $this->http->lastRequest()->header('Idempotency-Key'));

        $client->checkout()->createSession(self::basket(), ['idempotencyKey' => false]);
        self::assertFalse($this->http->lastRequest()->hasHeader('Idempotency-Key'));
    }

    public function testQueryParametersAreEncodedAndNullsOmitted(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', ['data' => [], 'pagination' => []]));

        $this->client()->orders()->list(['search' => '+966512349999', 'page' => 2, 'status' => null]);

        $request = $this->http->lastRequest();
        self::assertStringContainsString('search=%2B966512349999', $request->url);
        self::assertSame(['search' => '+966512349999', 'page' => '2'], $request->query());
    }

    public function testRequestIdComesFromTheEnvelopeThenTheHeader(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1], uuid: 'env-uuid'), ['X-Request-Id' => 'hdr-id']);
        $this->http->json(200, ['success' => true, 'data' => ['all' => 1]], ['X-Request-Id' => 'hdr-only']);
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]), ['Idempotent-Replay' => 'true']);

        $orders = $this->client()->orders();
        self::assertSame('env-uuid', $orders->counts()->requestId);
        self::assertSame('hdr-only', $orders->counts()->requestId);

        $replayed = $orders->counts();
        self::assertTrue($replayed->replayed);
        self::assertSame('req-0001', $replayed->requestId);
    }

    public function testTheLoggerSeesRequestMetadataButNeverTheKeyOrTheSearchTerm(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', ['data' => [], 'pagination' => []]));

        $this->client()->orders()->list(['search' => 'Noura Al-Shammari']);

        self::assertCount(1, $this->logs);
        [$level, , $fields] = $this->logs[0];
        self::assertSame('info', $level);
        self::assertSame('GET', $fields['method']);
        self::assertSame('/merchant/orders', $fields['path']);
        self::assertSame(200, $fields['status']);
        self::assertSame(1, $fields['attempt']);
        self::assertSame('SUCCESS', $fields['code']);
        self::assertSame('req-0001', $fields['requestId']);
        self::assertIsInt($fields['durationMs']);
        $serialised = json_encode($this->logs, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::API_KEY, $serialised);
        self::assertStringNotContainsString('Noura', $serialised);
    }
}
