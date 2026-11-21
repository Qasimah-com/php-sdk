<?php

declare(strict_types=1);

namespace Qasimha\Tests\Live;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use Qasimha\Client;
use Qasimha\Config;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\PermissionException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\WebhookDelivery;
use Qasimha\Webhook\EventType;

/**
 * The cart contract bench (tests/cart-api/cart-contract-test.sh) run through the SDK. Skipped
 * unless QASIMHA_API_KEY and QASIMHA_BASE_URL are set; the webhook endpoint round trip also needs
 * QASIMHA_WEBHOOKS_API_KEY, a key with the webhooks:manage scope, and the plan quote
 * QASIMHA_PUBLISHABLE_KEY, the account's publishable key.
 */
final class SmokeTest extends TestCase
{
    private const WEBHOOK_URL = 'https://example.com/qasimha-sdk-test';
    private const WEBHOOK_DESCRIPTION = 'SDK live smoke (php)';

    private static Client $client;
    private static string $reference;

    /** @var list<string> */
    private static array $trace = [];

    public static function setUpBeforeClass(): void
    {
        $apiKey = getenv('QASIMHA_API_KEY');
        $baseUrl = getenv('QASIMHA_BASE_URL');
        if ($apiKey === false || $apiKey === '' || $baseUrl === false || $baseUrl === '') {
            self::markTestSkipped('QASIMHA_API_KEY and QASIMHA_BASE_URL are not set');
        }
        self::$client = self::clientFor($apiKey, $baseUrl);
        self::$reference = 'SDKPHP-' . gmdate('His') . '-' . bin2hex(random_bytes(2));
    }

    public function testACreateSessionWithAThreeLineBasket(): string
    {
        try {
            $session = self::$client->checkout()->createSession(self::basket(self::$reference . '-A'));
            self::assertStringStartsWith('https', (string) $session->paymentUrl, 'a created session carries a payment URL');
            self::assertNotSame('', $session->orderId);

            return $session->orderId;
        } catch (OrderDeclinedException $exception) {
            self::assertNotNull($exception->orderId, 'a non-payable order still returns the order id');
            self::assertSame('ORDER_DECLINED', $exception->errorCode);

            return $exception->orderId;
        }
    }

    #[Depends('testACreateSessionWithAThreeLineBasket')]
    public function testBTheBasketReadsBackOnTheOrder(string $orderId): string
    {
        $order = self::$client->orders()->get($orderId);

        self::assertSame($orderId, $order->id);
        self::assertSame(self::$reference . '-A', $order->orderReferenceId);
        self::assertCount(3, $order->items);
        $bySku = [];
        foreach ($order->items as $item) {
            $bySku[(string) $item->sku] = $item;
        }
        self::assertSame(3, $bySku['SKU-2']->quantity, 'quantity preserved');
        self::assertSame(45.0, $bySku['SKU-2']->unitPrice);
        self::assertSame('digital', $bySku['SKU-3']->type, 'item type preserved');
        self::assertSame(1302.10, $order->totalAmount);
        self::assertNotNull($order->status);
        self::assertNotNull($order->customer);

        return $orderId;
    }

    #[Depends('testBTheBasketReadsBackOnTheOrder')]
    public function testB2TheOrderIsFoundByItsReference(string $orderId): void
    {
        $order = self::$client->orders()->getByReference(self::$reference . '-A');

        self::assertSame($orderId, $order->id);
        self::assertSame(self::$reference . '-A', $order->orderReferenceId);
        self::assertCount(3, $order->items);
        self::assertSame(1302.10, $order->totalAmount);
        self::assertMatchesRegularExpression('/^[A-Za-z]+$/', (string) $order->status, 'status is exposed as a name');

        try {
            self::$client->orders()->getByReference(self::$reference . '-NEVER');
            self::fail('an unknown reference is not found');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
        }

        try {
            self::$client->orders()->getByReference(strtolower(self::$reference) . '-a');
            self::fail('the match is case-sensitive');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
        }
    }

    public function testCTheBasketHasToAddUp(): void
    {
        $cart = self::basket(self::$reference . '-C');
        $cart['totalAmount'] = 10.00;
        $cart['taxAmount'] = 0;
        $cart['shippingAmount'] = 0;
        $cart['discountAmount'] = 0;
        $cart['items'] = [self::item('SKU-9', 'Laptop', 'physical', 1, 5000.00)];

        try {
            self::$client->checkout()->createSession($cart);
            self::fail('lines that do not sum to the total must be refused');
        } catch (ValidationException $exception) {
            self::assertSame('VALIDATION_ERROR', $exception->errorCode);
            self::assertNotNull($exception->fieldMessage('TotalAmount'));
            self::assertNull($exception->httpStatus, 'refused before sending');
        }
    }

    #[Depends('testBTheBasketReadsBackOnTheOrder')]
    public function testFTheSameReferenceTwiceIsADuplicate(string $orderId): void
    {
        try {
            self::$client->checkout()->createSession(self::basket(self::$reference . '-A'));
            self::fail('a duplicate is a conflict');
        } catch (DuplicateOrderReferenceException $exception) {
            self::assertSame(409, $exception->httpStatus);
            self::assertSame($orderId, $exception->existingOrderId, 'hands back the order already open');
            self::assertSame(1, $exception->attempt);
        }
    }

    public function testGAnArabicProductName(): void
    {
        $cart = self::basket(self::$reference . '-G');
        $cart['totalAmount'] = 250.00;
        $cart['taxAmount'] = 0;
        $cart['shippingAmount'] = 0;
        $cart['discountAmount'] = 0;
        $cart['items'] = [self::item('SKU-AR', 'سماعات لاسلكية', 'physical', 1, 250.00)];

        try {
            $orderId = self::$client->checkout()->createSession($cart)->orderId;
        } catch (OrderDeclinedException $exception) {
            $orderId = (string) $exception->orderId;
        }

        $order = self::$client->orders()->get($orderId);
        self::assertSame('سماعات لاسلكية', $order->items[0]->name);
    }

    public function testHAReferenceWithSlashesIsLookedUpAsItIs(): void
    {
        $reference = self::$reference . '-H/2026/1';
        $cart = self::basket($reference);
        $cart['totalAmount'] = 250.00;
        $cart['taxAmount'] = 0;
        $cart['shippingAmount'] = 0;
        $cart['discountAmount'] = 0;
        $cart['items'] = [self::item('SKU-H', 'Desk lamp', 'physical', 1, 250.00)];

        try {
            $orderId = self::$client->checkout()->createSession($cart)->orderId;
        } catch (OrderDeclinedException $exception) {
            $orderId = (string) $exception->orderId;
        }

        $order = self::$client->orders()->getByReference($reference);
        self::assertSame($orderId, $order->id);
        self::assertSame($reference, $order->orderReferenceId);
    }

    #[Depends('testBTheBasketReadsBackOnTheOrder')]
    public function testListFindsTheOrderByReference(string $orderId): void
    {
        $page = self::$client->orders()->list(['search' => self::$reference . '-A', 'pageSize' => 5]);

        self::assertGreaterThanOrEqual(1, $page->pagination->totalItems);
        $ids = array_map(static fn ($row): string => $row->id, $page->items);
        self::assertContains($orderId, $ids);
        self::assertSame(self::$reference . '-A', $page->items[0]->orderReferenceId);
        self::assertNotNull($page->items[0]->status);
        self::assertMatchesRegularExpression('/^[A-Za-z]+$/', (string) $page->items[0]->status, 'status is exposed as a name');
    }

    public function testCountsAreReadable(): void
    {
        $counts = self::$client->orders()->counts();
        self::assertGreaterThanOrEqual(1, $counts->all);
        self::assertGreaterThanOrEqual(0, $counts->captured);
    }

    public function testPlansAreQuotedWithThePublishableKeyAlone(): void
    {
        $publishableKey = getenv('QASIMHA_PUBLISHABLE_KEY');
        if ($publishableKey === false || $publishableKey === '') {
            self::markTestSkipped('QASIMHA_PUBLISHABLE_KEY is not set');
        }
        $configured = self::clientFor(
            (string) getenv('QASIMHA_API_KEY'),
            (string) getenv('QASIMHA_BASE_URL'),
            $publishableKey
        )->checkout();

        $quote = $configured->getPlans(1200);
        self::assertSame('SAR', $quote->currency);
        self::assertNotNull($quote->merchantName);
        self::assertSame(100.0, $quote->minAmount);
        self::assertGreaterThanOrEqual(1200.0, $quote->maxAmount);
        self::assertCount(3, $quote->plans, 'the policy offers three plans for 1200');
        foreach ($quote->plans as $plan) {
            self::assertGreaterThanOrEqual(2, $plan->instalments);
            self::assertNotNull($plan->frequency);
            self::assertGreaterThan(0.0, $plan->instalmentAmount);
            self::assertGreaterThan(0.0, $plan->firstInstalmentAmount);
            self::assertGreaterThan(0.0, $plan->lastInstalmentAmount);
            self::assertGreaterThanOrEqual(0.0, $plan->feesIncludingVat);
            self::assertEqualsWithDelta(1200.0 + (float) $plan->feesIncludingVat, (float) $plan->totalPayable, 0.011);
            self::assertNotNull($plan->shariaCompliant);
        }

        $below = self::$client->checkout()->getPlans(50, ['publishableKey' => $publishableKey]);
        self::assertSame([], $below->plans, 'below minAmount the list is empty, not an error');
        self::assertSame($quote->minAmount, $below->minAmount);
        self::assertSame($quote->maxAmount, $below->maxAmount);
    }

    public function testTheOrdersKeyCannotManageWebhookEndpoints(): void
    {
        try {
            self::$client->webhookEndpoints()->list();
            self::fail('a key without webhooks:manage is refused');
        } catch (PermissionException $exception) {
            self::assertSame(403, $exception->httpStatus);
        }
    }

    public function testWebhookEndpointRoundTrip(): void
    {
        $key = getenv('QASIMHA_WEBHOOKS_API_KEY');
        if ($key === false || $key === '') {
            self::markTestSkipped('QASIMHA_WEBHOOKS_API_KEY is not set');
        }
        $endpoints = self::clientFor($key, (string) getenv('QASIMHA_BASE_URL'))->webhookEndpoints();
        foreach ($endpoints->list() as $leftover) {
            if ($leftover->url === self::WEBHOOK_URL && $leftover->description === self::WEBHOOK_DESCRIPTION) {
                $endpoints->delete($leftover->id);
            }
        }

        $created = $endpoints->create([
            'url' => self::WEBHOOK_URL,
            'description' => self::WEBHOOK_DESCRIPTION,
            'events' => [EventType::ORDER_CONFIRMED, EventType::ORDER_REFUNDED],
        ]);
        $id = $created->id;
        $failure = null;
        try {
            self::assertStringStartsWith('whsec_', $created->secret);
            self::assertSame(substr($created->secret, -4), $created->secretHint);
            self::assertArrayNotHasKey('secret', $created->raw);
            self::assertTrue($created->isActive);
            self::assertSame(self::WEBHOOK_URL, $created->url);
            self::assertSame([EventType::ORDER_CONFIRMED, EventType::ORDER_REFUNDED], $created->events);
            self::assertNull($created->previousSecretExpiresAt);

            $ids = array_map(static fn ($endpoint): string => $endpoint->id, $endpoints->list());
            self::assertContains($id, $ids);
            self::assertSame(self::WEBHOOK_DESCRIPTION, $endpoints->get($id)->description);

            $ping = $endpoints->ping($id);
            self::assertSame($id, $ping->endpointId);
            self::assertStringStartsWith('evt_', (string) $ping->eventId);

            $delivery = self::awaitDelivery($endpoints, $id);
            self::assertNotNull($delivery, 'the ping shows up in the delivery log');
            self::assertSame(EventType::PING, $delivery->eventType);
            self::assertContains($delivery->status, ['Pending', 'Succeeded', 'Failed']);
            self::assertNull($delivery->orderId);
            self::assertNotNull($delivery->eventId);
            self::assertGreaterThanOrEqual(1, (int) $delivery->maxAttempts);

            $replayed = $endpoints->replayDelivery($id, $delivery->id);
            self::assertSame($delivery->id, $replayed->replayOfId);
            self::assertNotSame($delivery->id, $replayed->id);
            self::assertSame(EventType::PING, $replayed->eventType);

            $updated = $endpoints->update($id, ['isActive' => false, 'description' => self::WEBHOOK_DESCRIPTION . ' paused']);
            self::assertFalse($updated->isActive);
            self::assertSame(self::WEBHOOK_DESCRIPTION . ' paused', $updated->description);
            self::assertNotNull($updated->updatedAt);
            self::assertSame($created->secretHint, $updated->secretHint);

            $rotated = $endpoints->rotateSecret($id);
            self::assertStringStartsWith('whsec_', $rotated->secret);
            self::assertNotSame($created->secret, $rotated->secret);
            self::assertSame(substr($rotated->secret, -4), $rotated->secretHint);
            self::assertNotNull($rotated->previousSecretExpiresAt);
            self::assertFalse($rotated->isActive);
            self::assertSame($rotated->secretHint, $endpoints->get($id)->secretHint);
        } catch (\Throwable $exception) {
            $failure = $exception;
        }
        try {
            $endpoints->delete($id);
        } catch (\Throwable $cleanup) {
            $failure ??= $cleanup;
            self::fail(sprintf(
                "%s\nDeleting the endpoint afterwards: %s\nRequests:\n%s",
                $failure->getMessage(),
                $cleanup === $failure ? 'was the failure' : $cleanup->getMessage(),
                implode("\n", self::$trace)
            ));
        }
        if ($failure !== null) {
            self::fail($failure->getMessage() . "\nRequests:\n" . implode("\n", self::$trace));
        }

        try {
            $endpoints->get($id);
            self::fail('a deleted endpoint is not found');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
        }
        $ids = array_map(static fn ($endpoint): string => $endpoint->id, $endpoints->list());
        self::assertNotContains($id, $ids);
    }

    private static function clientFor(string $apiKey, string $baseUrl, ?string $publishableKey = null): Client
    {
        $resolveTo = getenv('QASIMHA_RESOLVE_TO');

        return new Client(Config::fromApiKey($apiKey, ($publishableKey === null ? [] : ['publishableKey' => $publishableKey]) + [
            'baseUrl' => $baseUrl,
            'timeout' => 60000,
            'logger' => static function (string $level, string $message, array $fields): void {
                self::$trace[] = sprintf(
                    '%s %s -> %s %s attempt %d (%s)',
                    $fields['method'] ?? '?',
                    $fields['path'] ?? '?',
                    (string) ($fields['status'] ?? '-'),
                    (string) ($fields['code'] ?? '-'),
                    (int) ($fields['attempt'] ?? 0),
                    $message
                );
            },
            'transport' => new LiveCurlTransport(
                $resolveTo === false || $resolveTo === '' ? null : $resolveTo,
                getenv('QASIMHA_TLS_INSECURE') === '1'
            ),
        ]));
    }

    private static function awaitDelivery(\Qasimha\Resource\WebhookEndpoints $endpoints, string $id): ?WebhookDelivery
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            sleep(1);
            foreach ($endpoints->listDeliveries($id, ['pageSize' => 5])->items as $row) {
                if ($row->eventType === EventType::PING) {
                    return $row;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function basket(string $reference): array
    {
        return [
            'orderReferenceId' => $reference,
            'totalAmount' => 1302.10,
            'taxAmount' => 173.10,
            'shippingAmount' => 25.00,
            'discountAmount' => 50.00,
            'currencyCode' => 'SAR',
            'countryCode' => 'SA',
            'description' => 'Cart contract test',
            'paymentType' => 'pay_by_instalments',
            'instalments' => 4,
            'items' => [
                self::item('SKU-1', 'Wireless Headphones', 'physical', 1, 899.00),
                self::item('SKU-2', 'USB-C Cable', 'physical', 3, 45.00),
                self::item('SKU-3', 'Extended Warranty', 'digital', 1, 120.00),
            ],
            'consumer' => [
                'firstName' => 'Noura',
                'lastName' => 'Al-Shammari',
                'phoneNumber' => '+966512349999',
                'email' => 'cart-shopper@qasimha.test',
                'nationalId' => null,
            ],
            'shippingAddress' => [
                'firstName' => 'Noura',
                'lastName' => 'Al-Shammari',
                'line1' => 'King Fahd Rd',
                'line2' => null,
                'city' => 'Riyadh',
                'region' => 'Riyadh',
                'postalCode' => '12345',
                'countryCode' => 'SA',
                'phoneNumber' => '+966512349999',
            ],
            'billingAddress' => null,
            'riskAssessment' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function item(string $reference, string $name, string $type, int $quantity, float $unitPrice): array
    {
        return [
            'referenceId' => $reference,
            'name' => $name,
            'type' => $type,
            'sku' => $reference,
            'quantity' => $quantity,
            'unitPrice' => $unitPrice,
            'totalAmount' => round($quantity * $unitPrice, 2),
            'taxAmount' => 0,
            'discountAmount' => 0,
            'imageUrl' => null,
        ];
    }
}
