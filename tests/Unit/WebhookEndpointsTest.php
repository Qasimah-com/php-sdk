<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use LogicException;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\PermissionException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\WebhookEndpoint;
use Qasimha\Model\WebhookEndpointWithSecret;
use Qasimha\Tests\Support\SdkTestCase;
use Qasimha\Webhook\EventType;

final class WebhookEndpointsTest extends SdkTestCase
{
    private const ID = 'a81cce0b-35c7-45e0-a212-0c9f0969ddf4';
    private const DELIVERY_ID = '6e44f7d4-a878-4e1c-9148-e7f8745fb50d';

    public function testCreateSendsTheNormalisedBodyAndReturnsTheSecretOnce(): void
    {
        $this->http->queue(self::fixtureResponse('webhook-endpoint-create.json', 201));

        $created = $this->client()->webhookEndpoints()->create([
            'url' => ' https://example.com/qasimha-webhook ',
            'description' => 'SDK fixture endpoint',
            'events' => ['order.confirmed', 'ORDER.REFUNDED', 'order.completed'],
        ]);

        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('/api/v1/merchant/webhooks', $request->path());
        self::assertTrue($request->hasHeader('Idempotency-Key'));
        self::assertSame([
            'url' => 'https://example.com/qasimha-webhook',
            'description' => 'SDK fixture endpoint',
            'events' => ['order.confirmed', 'order.refunded'],
        ], $request->json());

        self::assertInstanceOf(WebhookEndpointWithSecret::class, $created);
        self::assertInstanceOf(WebhookEndpoint::class, $created);
        self::assertSame(self::ID, $created->id);
        self::assertSame('https://example.com/qasimha-webhook', $created->url);
        self::assertSame('SDK fixture endpoint', $created->description);
        self::assertSame(['order.confirmed', 'order.refunded'], $created->events);
        self::assertTrue($created->isActive);
        self::assertSame('whsec_REDACTED_b877', $created->secret);
        self::assertSame('b877', $created->secretHint);
        self::assertNull($created->previousSecretExpiresAt);
        self::assertSame('2026-09-25T23:42:29.5562693Z', $created->createdAt);
        self::assertNull($created->updatedAt);
        self::assertSame('9b2016cc-4c8a-453a-9185-46220744cb18', $created->requestId);
        self::assertFalse($created->replayed);
        self::assertArrayNotHasKey('secret', $created->raw);
        self::assertSame('b877', $created->raw['secretHint']);
    }

    public function testCreateOmitsDescriptionAndEventsWhenNotGiven(): void
    {
        $this->http->json(201, self::envelope('WEBHOOK_CREATED', ['id' => 'w', 'url' => 'https://shop.example/hook', 'secret' => 'whsec_x', 'secretHint' => 'ec_x', 'events' => []]));

        $created = $this->client()->webhookEndpoints()->create(['url' => 'https://shop.example/hook']);

        self::assertSame(['url' => 'https://shop.example/hook'], $this->http->lastRequest()->json());
        self::assertSame([], $created->events);
        self::assertNull($created->description);
        self::assertNull($created->isActive);
    }

    public function testTheSecretIsNeverLoggedDumpedOrSerialised(): void
    {
        $this->http->queue(self::fixtureResponse('webhook-endpoint-create.json', 201));
        $this->http->queue(self::fixtureResponse('webhook-endpoint-rotate-secret.json'));
        $endpoints = $this->client()->webhookEndpoints();

        $created = $endpoints->create(['url' => 'https://example.com/qasimha-webhook']);
        $rotated = $endpoints->rotateSecret($created->id);

        self::assertCount(2, $this->logs);
        self::assertStringNotContainsString('whsec_', json_encode($this->logs, JSON_THROW_ON_ERROR));

        foreach ([$created, $rotated] as $model) {
            $dump = print_r($model, true);
            self::assertStringNotContainsString('whsec_', $dump);
            self::assertStringContainsString('***', $dump);
            self::assertStringContainsString(self::ID, $dump);

            ob_start();
            var_dump($model);
            self::assertStringNotContainsString('whsec_', (string) ob_get_clean());

            $json = json_encode($model, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('whsec_', $json);
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            self::assertSame('***', $decoded['secret']);
            self::assertSame(self::ID, $decoded['id']);
            self::assertArrayNotHasKey('secret', $decoded['raw']);

            try {
                serialize($model);
                self::fail('expected LogicException');
            } catch (LogicException $exception) {
                self::assertStringContainsString('cannot be serialised', $exception->getMessage());
                self::assertStringNotContainsString('whsec_', $exception->getMessage());
            }
        }

        self::assertSame('whsec_REDACTED_be3e', $rotated->secret);
        self::assertSame('be3e', $rotated->secretHint);
    }

    public function testCreateIsValidatedLocally(): void
    {
        $endpoints = $this->client()->webhookEndpoints();
        $cases = [
            [[], 'Url', 'is required'],
            [['url' => ''], 'Url', 'is required'],
            [['url' => 'http://example.com/hook'], 'Url', 'must use https://'],
            [['url' => 'shop.example/hook'], 'Url', 'must use https://'],
            [['url' => 'https:'], 'Url', 'must be an absolute URL'],
            [['url' => 'https://user:pw@example.com/hook'], 'Url', 'must not carry credentials'],
            [['url' => 'https://example.com/hook#frag'], 'Url', 'must not carry a fragment'],
            [['url' => 'https://example.com/ho ok'], 'Url', 'must not contain whitespace or control characters'],
            [['url' => 'https://example.com/' . str_repeat('a', 1005)], 'Url', 'must be at most 1024 characters'],
            [['url' => 'https://example.com/hook', 'description' => str_repeat('d', 201)], 'Description', 'must be at most 200 characters'],
            [['url' => 'https://example.com/hook', 'events' => 'order.confirmed'], 'Events', 'must be a list of event names'],
            [['url' => 'https://example.com/hook', 'events' => ['order.confirmed', 'order.shipped']], 'Events[1]', 'must be one of order.confirmed, order.declined, order.fulfilled, order.partially_fulfilled, order.refunded, order.partially_refunded, order.voided, order.cancelled, order.expired, checkout_link.expired'],
            [['url' => 'https://example.com/hook', 'events' => ['ping']], 'Events[0]', 'must be one of order.confirmed, order.declined, order.fulfilled, order.partially_fulfilled, order.refunded, order.partially_refunded, order.voided, order.cancelled, order.expired, checkout_link.expired'],
            [['url' => 'https://example.com/hook', 'events' => [7]], 'Events[0]', 'must be one of order.confirmed, order.declined, order.fulfilled, order.partially_fulfilled, order.refunded, order.partially_refunded, order.voided, order.cancelled, order.expired, checkout_link.expired'],
        ];
        foreach ($cases as [$input, $field, $message]) {
            try {
                $endpoints->create($input);
                self::fail('expected ValidationException for ' . json_encode($input, JSON_THROW_ON_ERROR));
            } catch (ValidationException $exception) {
                self::assertSame($message, $exception->fieldMessage($field), json_encode($input, JSON_THROW_ON_ERROR));
                self::assertNull($exception->httpStatus);
            }
        }
        self::assertSame([], $this->http->requests);
    }

    public function testCreateMapsTheApiRefusals(): void
    {
        $endpoints = $this->client()->webhookEndpoints();

        $this->http->json(403, self::envelope('FORBIDDEN', null, false, message: 'Missing scope webhooks:manage'));
        try {
            $endpoints->create(['url' => 'https://example.com/hook']);
            self::fail('expected PermissionException');
        } catch (PermissionException $exception) {
            self::assertSame(403, $exception->httpStatus);
            self::assertSame('Missing scope webhooks:manage', $exception->getMessage());
        }

        $this->http->json(400, self::envelope('LIMIT_EXCEEDED', null, false, message: 'Maximum 5 webhook endpoints per account.'));
        try {
            $endpoints->create(['url' => 'https://example.com/hook']);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('LIMIT_EXCEEDED', $exception->errorCode);
            self::assertSame(400, $exception->httpStatus);
        }

        $this->http->json(400, self::envelope('URL_PRIVATE', null, false, message: 'url must point at a public host'));
        try {
            $endpoints->create(['url' => 'https://10.0.0.1/hook']);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('URL_PRIVATE', $exception->errorCode);
        }
        self::assertCount(3, $this->http->requests);
    }

    public function testListMapsTheArrayAnswer(): void
    {
        $endpoints = $this->client()->webhookEndpoints();

        $this->http->queue(self::fixtureResponse('webhook-endpoint-list.json'));
        $list = $endpoints->list();
        self::assertSame('GET', $this->http->lastRequest()->method);
        self::assertSame('/api/v1/merchant/webhooks', $this->http->lastRequest()->path());
        self::assertCount(1, $list);
        self::assertNotInstanceOf(WebhookEndpointWithSecret::class, $list[0]);
        self::assertSame(self::ID, $list[0]->id);
        self::assertSame('https://example.com/qasimha-webhook', $list[0]->url);
        self::assertSame(['order.confirmed', 'order.refunded'], $list[0]->events);
        self::assertTrue($list[0]->isActive);
        self::assertSame('b877', $list[0]->secretHint);
        self::assertSame('2026-09-25T23:42:29.556269Z', $list[0]->createdAt);
        self::assertNull($list[0]->updatedAt);
        self::assertArrayNotHasKey('secret', $list[0]->raw);

        $this->http->json(200, self::envelope('SUCCESS', []));
        self::assertSame([], $endpoints->list());

        $this->http->json(403, self::envelope('FORBIDDEN', null, false));
        $this->expectException(PermissionException::class);
        $endpoints->list();
    }

    public function testGetUpdateAndDelete(): void
    {
        $endpoints = $this->client()->webhookEndpoints();

        $this->http->queue(self::fixtureResponse('webhook-endpoint-get.json'));
        $endpoint = $endpoints->get(self::ID);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID, $this->http->lastRequest()->path());
        self::assertSame(self::ID, $endpoint->id);
        self::assertSame('SDK fixture endpoint', $endpoint->description);
        self::assertTrue($endpoint->isActive);
        self::assertSame('2a428928-4a67-4e79-8c4f-f2b80ed1f24b', $endpoint->requestId);

        $this->http->queue(self::fixtureResponse('webhook-endpoint-update.json'));
        $updated = $endpoints->update(self::ID, ['description' => 'SDK fixture endpoint (paused)', 'isActive' => false]);
        $request = $this->http->lastRequest();
        self::assertSame('PUT', $request->method);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID, $request->path());
        self::assertSame('application/json; charset=utf-8', $request->header('Content-Type'));
        self::assertSame(['description' => 'SDK fixture endpoint (paused)', 'isActive' => false], $request->json());
        self::assertFalse($updated->isActive);
        self::assertSame('SDK fixture endpoint (paused)', $updated->description);
        self::assertSame('2026-09-25T23:42:37.3003779Z', $updated->updatedAt);
        self::assertSame('WEBHOOK_UPDATED', $updated->raw['isActive'] === false ? 'WEBHOOK_UPDATED' : '');

        $this->http->json(200, self::envelope('WEBHOOK_UPDATED', ['id' => self::ID, 'events' => []]));
        $endpoints->update(self::ID, ['events' => [], 'url' => 'https://shop.example/new']);
        self::assertSame('{"url":"https://shop.example/new","events":[]}', $this->http->lastRequest()->body);

        $this->http->queue(self::fixtureResponse('webhook-endpoint-delete.json'));
        $endpoints->delete(self::ID);
        $request = $this->http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID, $request->path());
        self::assertSame('', $request->body);
        self::assertFalse($request->hasHeader('Idempotency-Key'));

        $this->http->json(404, self::envelope('NOT_FOUND', null, false, message: 'Webhook endpoint not found'));
        try {
            $endpoints->get('missing');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame('Webhook endpoint not found', $exception->getMessage());
        }

        $this->http->json(404, self::envelope('NOT_FOUND', null, false));
        try {
            $endpoints->delete('missing');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
        }

        $this->http->json(403, self::envelope('FORBIDDEN', null, false));
        $this->expectException(PermissionException::class);
        $endpoints->update(self::ID, ['isActive' => true]);
    }

    public function testUpdateIsValidatedLocally(): void
    {
        $endpoints = $this->client()->webhookEndpoints();
        try {
            $endpoints->update(self::ID, ['isActive' => 'no', 'url' => 'http://example.com/hook', 'events' => ['nope']]);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be true or false', $exception->fieldMessage('IsActive'));
            self::assertSame('must use https://', $exception->fieldMessage('Url'));
            self::assertStringStartsWith('must be one of', (string) $exception->fieldMessage('Events[0]'));
        }
        self::assertSame([], $this->http->requests);
    }

    public function testRotateSecretPingDeliveriesAndReplay(): void
    {
        $endpoints = $this->client()->webhookEndpoints();

        $this->http->queue(self::fixtureResponse('webhook-endpoint-rotate-secret.json'));
        $rotated = $endpoints->rotateSecret(self::ID);
        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID . '/rotate-secret', $request->path());
        self::assertSame('', $request->body);
        self::assertTrue($request->hasHeader('Idempotency-Key'));
        self::assertSame('whsec_REDACTED_be3e', $rotated->secret);
        self::assertSame('be3e', $rotated->secretHint);
        self::assertSame('2026-09-26T23:42:37.8012856Z', $rotated->previousSecretExpiresAt);
        self::assertFalse($rotated->isActive);
        self::assertArrayNotHasKey('secret', $rotated->raw);

        $this->http->queue(self::fixtureResponse('webhook-endpoint-ping.json', 202));
        $ping = $endpoints->ping(self::ID);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID . '/ping', $this->http->lastRequest()->path());
        self::assertSame('evt_a05fd3fddfea4ac8bf76a442e3cf441d', $ping->eventId);
        self::assertSame(self::ID, $ping->endpointId);
        self::assertSame('d7ac4270-3c42-4a92-a733-9c1d7865eefe', $ping->requestId);

        $this->http->queue(self::fixtureResponse('webhook-endpoint-deliveries.json'));
        $page = $endpoints->listDeliveries(self::ID, ['status' => 'Pending', 'pageSize' => 5]);
        $request = $this->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID . '/deliveries', $request->path());
        self::assertSame(['status' => 'Pending', 'pageSize' => '5'], $request->query());
        self::assertCount(1, $page->items);
        self::assertSame(1, $page->pagination->totalItems);
        self::assertSame(5, $page->pagination->pageSize);
        self::assertSame(1, $page->pagination->totalPages);
        $delivery = $page->items[0];
        self::assertSame(self::DELIVERY_ID, $delivery->id);
        self::assertSame('a05fd3fd-dfea-4ac8-bf76-a442e3cf441d', $delivery->eventId);
        self::assertSame(EventType::PING, $delivery->eventType);
        self::assertNull($delivery->orderId);
        self::assertNull($delivery->orderReferenceId);
        self::assertSame('Pending', $delivery->status);
        self::assertSame(1, $delivery->attempts);
        self::assertSame(11, $delivery->maxAttempts);
        self::assertSame('2026-09-25T23:43:33.380257Z', $delivery->nextAttemptAt);
        self::assertSame('2026-09-25T23:42:33.380257Z', $delivery->lastAttemptAt);
        self::assertSame(405, $delivery->lastStatusCode);
        self::assertSame('HTTP 405', $delivery->lastError);
        self::assertStringStartsWith('<!doctype html>', (string) $delivery->responseSnippet);
        self::assertSame(759, $delivery->durationMs);
        self::assertNull($delivery->succeededAt);
        self::assertNull($delivery->replayOfId);
        self::assertSame('2026-09-25T23:42:32.433581Z', $delivery->createdAt);

        $this->http->json(200, self::envelope('SUCCESS', ['data' => [], 'pagination' => ['totalItems' => 0, 'page' => 1, 'pageSize' => 20, 'totalPages' => 0]]));
        $empty = $endpoints->listDeliveries(self::ID);
        self::assertSame([], $empty->items);
        self::assertSame([], $this->http->lastRequest()->query());

        $this->http->queue(self::fixtureResponse('webhook-endpoint-replay.json', 202));
        $replayed = $endpoints->replayDelivery(self::ID, self::DELIVERY_ID);
        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('/api/v1/merchant/webhooks/' . self::ID . '/deliveries/' . self::DELIVERY_ID . '/replay', $request->path());
        self::assertTrue($request->hasHeader('Idempotency-Key'));
        self::assertSame('2743654e-550b-458d-bfe2-ad3338d47807', $replayed->id);
        self::assertSame(self::DELIVERY_ID, $replayed->replayOfId);
        self::assertSame('Pending', $replayed->status);
        self::assertSame(0, $replayed->attempts);
        self::assertNull($replayed->lastStatusCode);
        self::assertNull($replayed->lastAttemptAt);
        self::assertSame('b2e0f756-f6a1-425b-bc64-a8df16290d2c', $replayed->requestId);

        $this->http->json(404, self::envelope('NOT_FOUND', null, false, message: 'Delivery not found'));
        try {
            $endpoints->replayDelivery(self::ID, 'missing');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame('Delivery not found', $exception->getMessage());
        }

        $this->http->json(404, self::envelope('NOT_FOUND', null, false));
        try {
            $endpoints->ping('missing');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
        }

        $this->http->json(403, self::envelope('FORBIDDEN', null, false));
        try {
            $endpoints->rotateSecret(self::ID);
            self::fail('expected PermissionException');
        } catch (PermissionException $exception) {
            self::assertSame(403, $exception->httpStatus);
        }

        $this->http->json(403, self::envelope('FORBIDDEN', null, false));
        $this->expectException(PermissionException::class);
        $endpoints->listDeliveries(self::ID);
    }

    public function testIdsAreRequiredAndEncoded(): void
    {
        $endpoints = $this->client()->webhookEndpoints();

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'a/b']));
        $endpoints->get('a/b');
        self::assertSame('/api/v1/merchant/webhooks/a%2Fb', $this->http->lastRequest()->path());

        try {
            $endpoints->replayDelivery(self::ID, ' ');
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $exception) {
            self::assertSame('A delivery id is required', $exception->getMessage());
        }

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A webhook endpoint id is required');
        $endpoints->delete('');
    }

    public function testTheEventCatalogue(): void
    {
        self::assertCount(10, EventType::ALL);
        self::assertSame('order.confirmed', EventType::normalize('Order.Completed'));
        self::assertSame('order.expired', EventType::normalize(' ORDER.EXPIRED '));
        self::assertSame('checkout_link.expired', EventType::normalize(EventType::CHECKOUT_LINK_EXPIRED));
        self::assertNull(EventType::normalize('ping'));
        self::assertNull(EventType::normalize(''));
        self::assertNull(EventType::normalize('order.shipped'));
    }
}
