<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\ValidationException;
use Qasimha\Request\CreateSessionRequest;
use Qasimha\Tests\Support\SdkTestCase;

final class CheckoutTest extends SdkTestCase
{
    public function testCreateSessionReturnsTheSessionAndFillsDefaults(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData('ord-1'), uuid: 'u-1'));

        $basket = self::basket();
        unset($basket['currencyCode'], $basket['countryCode'], $basket['paymentType'], $basket['instalments'], $basket['taxAmount']);
        $basket['totalAmount'] = 1129.00;
        $basket['merchantId'] = 'should-be-stripped';
        $basket['merchantUrl'] = ['success' => 'https://shop.example/ok', 'failure' => 'https://shop.example/no', 'cancel' => 'https://shop.example/x'];
        $session = $this->client()->checkout()->createSession($basket);

        self::assertSame('ord-1', $session->orderId);
        self::assertSame('https://checkout.example/pay/ord-1', $session->paymentUrl);
        self::assertSame('sess-0001', $session->providerSessionId);
        self::assertSame('New', $session->status);
        self::assertSame('u-1', $session->requestId);
        self::assertFalse($session->replayed);
        self::assertSame('ord-1', $session->raw['installmentId']);

        $body = $this->http->lastRequest()->json();
        self::assertSame('SAR', $body['currencyCode']);
        self::assertSame('SA', $body['countryCode']);
        self::assertArrayNotHasKey('paymentType', $body);
        self::assertArrayNotHasKey('language', $body);
        self::assertSame(4, $body['instalments']);
        self::assertSame(0.0, $body['taxAmount']);
        self::assertArrayNotHasKey('merchantId', $body);
        self::assertSame('https://shop.example/ok', $body['merchantUrl']['success']);
        self::assertSame('SKU-2', $body['items'][1]['sku']);
        self::assertSame(135.0, $body['items'][1]['totalAmount']);
    }

    public function testTypedRequestObjectsAreAccepted(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $request = CreateSessionRequest::fromArray(self::basket());

        $session = $this->client()->checkout()->createSession($request);

        self::assertSame('ord-0001', $session->orderId);
    }

    public function testPaymentTypeIsSentOnlyWhenGiven(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $basket = self::basket();
        $basket['paymentType'] = 'PAY_NOW';

        $this->client()->checkout()->createSession($basket);

        self::assertSame('pay_now', $this->http->lastRequest()->json()['paymentType']);
    }

    public function testLineTypeIsOptionalFreeText(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $basket = self::basket();
        unset($basket['items'][0]['type']);
        $basket['items'][1]['type'] = 'service';

        $this->client()->checkout()->createSession($basket);

        $items = $this->http->lastRequest()->json()['items'];
        self::assertNull($items[0]['type']);
        self::assertSame('service', $items[1]['type']);
        self::assertSame('digital', $items[2]['type']);
    }

    public function testLanguageIsSentInTheBodyWhenGiven(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $basket = self::basket();
        $basket['language'] = 'EN';
        $this->client()->checkout()->createSession($basket);
        self::assertSame('en', $this->http->lastRequest()->json()['language']);

        $qr = ['orderReferenceId' => 'QR-L', 'totalAmount' => 1154.00, 'items' => self::basket()['items']];
        $this->http->json(201, self::envelope('SESSION_CREATED', ['installmentId' => 'ord-qr', 'qrCodeUrl' => 'https://checkout.example/qr/1', 'status' => 'AwaitingCheckout']));
        $this->client()->checkout()->createQrSession($qr);
        self::assertArrayNotHasKey('language', $this->http->lastRequest()->json());

        $this->http->json(201, self::envelope('SESSION_CREATED', ['installmentId' => 'ord-qr', 'qrCodeUrl' => 'https://checkout.example/qr/1', 'status' => 'AwaitingCheckout']));
        $this->client()->checkout()->createQrSession($qr + ['language' => 'ar']);
        self::assertSame('ar', $this->http->lastRequest()->json()['language']);

        try {
            $this->client()->checkout()->createQrSession($qr + ['language' => 'fr']);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be one of ar, en', $exception->fieldMessage('Language'));
        }
        self::assertCount(3, $this->http->requests);
    }

    /** @return iterable<string, array{0: callable(array<string, mixed>): array<string, mixed>, 1: string, 2: string}> */
    public static function invalidBaskets(): iterable
    {
        yield 'empty cart' => [static function (array $b): array {
            $b['items'] = [];

            return $b;
        }, 'Items', 'at least one item'];
        yield 'zero quantity' => [static function (array $b): array {
            $b['items'][1]['quantity'] = 0;

            return $b;
        }, 'Items[1].Quantity', 'at least 1'];
        yield 'negative price' => [static function (array $b): array {
            $b['items'][0]['unitPrice'] = -899.00;

            return $b;
        }, 'Items[0].UnitPrice', 'negative'];
        yield 'three decimals' => [static function (array $b): array {
            $b['items'][0]['unitPrice'] = 899.005;

            return $b;
        }, 'Items[0].UnitPrice', 'two decimal'];
        yield 'line does not add up' => [static function (array $b): array {
            $b['items'][1]['totalAmount'] = 130.00;

            return $b;
        }, 'Items[1].TotalAmount', 'expected 135.00, got 130.00'];
        yield 'total does not add up' => [static function (array $b): array {
            $b['totalAmount'] = 10.00;

            return $b;
        }, 'TotalAmount', 'expected 1302.10, got 10.00'];
        yield 'missing shipping address' => [static function (array $b): array {
            unset($b['shippingAddress']);

            return $b;
        }, 'ShippingAddress', 'required'];
        yield 'unknown payment type' => [static function (array $b): array {
            $b['paymentType'] = 'pay_later';

            return $b;
        }, 'PaymentType', 'one of'];
        yield 'unknown language' => [static function (array $b): array {
            $b['language'] = 'fr';

            return $b;
        }, 'Language', 'one of'];
        yield 'line type too long' => [static function (array $b): array {
            $b['items'][0]['type'] = str_repeat('x', 51);

            return $b;
        }, 'Items[0].Type', '50'];
        yield 'blank line type' => [static function (array $b): array {
            $b['items'][0]['type'] = '   ';

            return $b;
        }, 'Items[0].Type', 'blank'];
        yield 'bad national id' => [static function (array $b): array {
            $b['consumer']['nationalId'] = '3123456789';

            return $b;
        }, 'Consumer.NationalId', '10 digits'];
        yield 'missing phone' => [static function (array $b): array {
            unset($b['consumer']['phoneNumber']);

            return $b;
        }, 'Consumer.PhoneNumber', 'required'];
        yield 'reference too long' => [static function (array $b): array {
            $b['orderReferenceId'] = str_repeat('x', 256);

            return $b;
        }, 'OrderReferenceId', '255'];
        yield 'no reference' => [static function (array $b): array {
            $b['orderReferenceId'] = '';

            return $b;
        }, 'OrderReferenceId', 'required'];
    }

    /**
     * @dataProvider invalidBaskets
     * @param callable(array<string, mixed>): array<string, mixed> $mutate
     */
    public function testBasketIsRefusedLocallyWithTheFailingFieldNamed(callable $mutate, string $field, string $fragment): void
    {
        try {
            $this->client()->checkout()->createSession($mutate(self::basket()));
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertStringContainsString($fragment, (string) $exception->fieldMessage($field), $exception->getMessage());
            self::assertNull($exception->httpStatus);
        }
        self::assertSame([], $this->http->requests, 'nothing must be sent');
    }

    public function testItemLevelDiscountCountsInTheLineIdentity(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $basket = self::basket();
        $basket['items'] = [['referenceId' => 'A', 'name' => 'A', 'type' => 'physical', 'quantity' => 2,
            'unitPrice' => '50.00', 'totalAmount' => 90, 'discountAmount' => '10']];
        $basket['totalAmount'] = 90 + 173.10 + 25 - 50;

        $this->client()->checkout()->createSession($basket);

        $body = $this->http->lastRequest()->json();
        self::assertSame(90.0, $body['items'][0]['totalAmount']);
        self::assertSame(50.0, $body['items'][0]['unitPrice']);
        self::assertSame(238.1, $body['totalAmount']);
    }

    public function testDuplicateOnTheFirstAttemptIsAnException(): void
    {
        $this->http->json(409, self::envelope(
            'DUPLICATE_ORDER_REFERENCE',
            ['installmentId' => 'ord-existing', 'paymentUrl' => 'https://checkout.example/pay/ord-existing'],
            false,
            message: 'Order reference already in use'
        ));

        try {
            $this->client()->checkout()->createSession(self::basket());
            self::fail('expected DuplicateOrderReferenceException');
        } catch (DuplicateOrderReferenceException $exception) {
            self::assertSame('ord-existing', $exception->existingOrderId);
            self::assertSame('https://checkout.example/pay/ord-existing', $exception->existingPaymentUrl);
            self::assertSame(1, $exception->attempt);
            self::assertSame(409, $exception->httpStatus);
            self::assertSame('DUPLICATE_ORDER_REFERENCE', $exception->errorCode);
            self::assertSame('Order reference already in use', $exception->getMessage());
        }
    }

    public function testDuplicateOnARetryIsTheEarlierSuccess(): void
    {
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->json(409, self::envelope(
            'DUPLICATE_ORDER_REFERENCE',
            ['installmentId' => 'ord-existing', 'paymentUrl' => null, 'status' => 'AwaitingCheckout'],
            false,
            uuid: 'u-dup'
        ));

        $session = $this->client()->checkout()->createSession(self::basket());

        self::assertSame('ord-existing', $session->orderId);
        self::assertNull($session->paymentUrl);
        self::assertSame('AwaitingCheckout', $session->status);
        self::assertSame('u-dup', $session->requestId);
        self::assertCount(2, $this->http->requests);
        self::assertCount(1, $this->sleeps);
        $infos = array_filter($this->logs, static fn (array $log): bool => $log[0] === 'info' && str_contains($log[1], 'duplicate'));
        self::assertCount(1, $infos);
    }

    public function testDuplicateOnARetryWithoutAnOrderIdStillThrows(): void
    {
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->json(409, self::envelope('DUPLICATE_ORDER_REFERENCE', null, false));

        $this->expectException(DuplicateOrderReferenceException::class);
        $this->client()->checkout()->createSession(self::basket());
    }

    public function testDeclinedOrderCarriesTheOrderId(): void
    {
        $this->http->json(422, self::envelope('ORDER_DECLINED', ['installmentId' => 'ord-declined', 'paymentUrl' => null, 'status' => 'Declined'], false, message: 'Declined'));

        try {
            $this->client()->checkout()->createSession(self::basket());
            self::fail('expected OrderDeclinedException');
        } catch (OrderDeclinedException $exception) {
            self::assertSame('ord-declined', $exception->orderId);
            self::assertSame(422, $exception->httpStatus);
            self::assertSame('ORDER_DECLINED', $exception->errorCode);
        }
    }

    public function testATwoHundredWithSuccessFalseIsAnError(): void
    {
        $this->http->json(201, self::envelope('ORDER_DECLINED', ['installmentId' => 'ord-x'], false));

        $this->expectException(OrderDeclinedException::class);
        $this->client()->checkout()->createSession(self::basket());
    }

    public function testPosSessionRequiresEmailAndChecksTheBasket(): void
    {
        $pos = [
            'orderReferenceId' => 'POS-1',
            'totalAmount' => 1154.00,
            'items' => self::basket()['items'],
            'consumer' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'phoneNumber' => '+966512349999'],
        ];
        try {
            $this->client()->checkout()->createPosSession($pos);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('is required', $exception->fieldMessage('Consumer.Email'));
        }

        $pos['consumer']['email'] = 'noura@example.test';
        $pos['totalAmount'] = 1000.00;
        try {
            $this->client()->checkout()->createPosSession($pos);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('expected 1154.00, got 1000.00', (string) $exception->fieldMessage('TotalAmount'));
        }

        $pos['totalAmount'] = 1154.00;
        $this->http->json(201, self::envelope('SESSION_CREATED', [
            'installmentId' => 'ord-pos', 'providerSessionId' => null,
            'checkoutUrl' => 'https://checkout.example/pay/ord-pos', 'status' => 'AwaitingCheckout',
        ]));
        $session = $this->client()->checkout()->createPosSession($pos);
        self::assertSame('ord-pos', $session->orderId);
        self::assertSame('https://checkout.example/pay/ord-pos', $session->checkoutUrl);
        self::assertSame('AwaitingCheckout', $session->status);
        self::assertSame('/api/v1/pay/pos/create', $this->http->lastRequest()->path());
        self::assertSame('SAR', $this->http->lastRequest()->json()['currencyCode']);
    }

    public function testQrSessionNormalisesADeclinedTwoHundredOne(): void
    {
        $qr = ['orderReferenceId' => 'QR-1', 'totalAmount' => 1154.00, 'items' => self::basket()['items']];
        $this->http->json(201, self::envelope('SESSION_CREATED', ['installmentId' => 'ord-qr', 'qrCodeUrl' => '', 'status' => 'Declined'], uuid: 'u-qr'));

        try {
            $this->client()->checkout()->createQrSession($qr);
            self::fail('expected OrderDeclinedException');
        } catch (OrderDeclinedException $exception) {
            self::assertSame('ord-qr', $exception->orderId);
            self::assertSame(201, $exception->httpStatus);
            self::assertSame('ORDER_DECLINED', $exception->errorCode);
            self::assertSame('u-qr', $exception->requestId);
        }

        $this->http->json(201, self::envelope('SESSION_CREATED', ['installmentId' => 'ord-qr2', 'qrCodeUrl' => 'https://checkout.example/qr/2', 'status' => 'AwaitingCheckout']));
        $session = $this->client()->checkout()->createQrSession($qr);
        self::assertSame('https://checkout.example/qr/2', $session->qrCodeUrl);
        self::assertSame('/api/v1/pay/qr/create', $this->http->lastRequest()->path());
        self::assertArrayNotHasKey('consumer', $this->http->lastRequest()->json());
    }
}
