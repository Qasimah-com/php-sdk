<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\PermissionException;
use Qasimha\Exception\ValidationException;
use Qasimha\Resource\Orders;
use Qasimha\Tests\Support\SdkTestCase;

final class OrdersTest extends SdkTestCase
{
    private const ORDER_ID = '5c4a3eb5-c2b1-4d0f-b32a-062c379cfeac';
    private const REFERENCE = 'CART-101412-9299-G';

    public function testListMapsTheRecordedFixture(): void
    {
        $this->http->queue(self::fixtureResponse('orders-list.json'));

        $page = $this->client()->orders()->list(['status' => 'declined', 'pageSize' => 2]);

        self::assertSame(['status' => 'declined', 'pageSize' => '2'], $this->http->lastRequest()->query());
        self::assertCount(2, $page->items);
        self::assertSame(19, $page->pagination->totalItems);
        self::assertSame(1, $page->pagination->page);
        self::assertSame(2, $page->pagination->pageSize);
        self::assertSame(10, $page->pagination->totalPages);
        self::assertSame('08bd4a65-79dd-46ee-8ee9-e6806313b740', $page->requestId);

        $row = $page->items[0];
        self::assertSame(self::ORDER_ID, $row->id);
        self::assertSame(self::REFERENCE, $row->orderReferenceId);
        self::assertSame('Declined', $row->status);
        self::assertSame('Online', $row->channel);
        self::assertSame(250.0, $row->totalAmount);
        self::assertSame('SAR', $row->currencyCode);
        self::assertSame('Noura Al-Shammari', $row->customerName);
        self::assertSame('+966512349999', $row->customerPhone);
        self::assertSame(4, $row->instalments);
        self::assertSame(0.0, $row->capturedAmount);
        self::assertNull($row->ejarContractNumber);
        self::assertSame('BNPL_POLICY_V41', $row->policyCode);
        self::assertSame('Declined', $row->raw['status']);
        self::assertSame(1302.10, $page->items[1]->totalAmount);
    }

    public function testGetMapsTheCuratedOrderAndKeepsTheRestInRaw(): void
    {
        $this->http->queue(self::fixtureResponse('order-detail.declined.json'));

        $order = $this->client()->orders()->get(self::ORDER_ID);

        self::assertSame('/api/v1/merchant/orders/' . self::ORDER_ID, $this->http->lastRequest()->path());
        self::assertSame(self::ORDER_ID, $order->id);
        self::assertSame(self::REFERENCE, $order->orderReferenceId);
        self::assertSame('Declined', $order->status);
        self::assertSame('PayByInstalments', $order->paymentType);
        self::assertSame('Online', $order->channel);
        self::assertNull($order->checkoutChannel);
        self::assertSame(250.0, $order->totalAmount);
        self::assertSame(0.0, $order->taxAmount);
        self::assertSame(0.0, $order->shippingAmount);
        self::assertSame(0.0, $order->discountAmount);
        self::assertSame('SAR', $order->currencyCode);
        self::assertSame('SA', $order->countryCode);
        self::assertSame('Cart contract test', $order->description);
        self::assertSame(4, $order->instalments);
        self::assertSame(0.0, $order->downPaymentAmount);
        self::assertNull($order->approvedAmount);
        self::assertSame(0.0, $order->refundableAmount);
        self::assertSame(0.0, $order->reversedAmount);
        self::assertNull($order->paymentUrl);
        self::assertSame('2026-09-25T10:14:13.592218Z', $order->createdAt);
        self::assertNull($order->confirmedAt);
        self::assertNull($order->contractNumber);

        self::assertNotNull($order->customer);
        self::assertSame('Noura Al-Shammari', $order->customer->name);
        self::assertSame('cart-shopper@qasimha.test', $order->customer->email);
        self::assertSame('+966512349999', $order->customer->phone);
        self::assertNull($order->customer->nationalId);
        self::assertArrayNotHasKey('nationalId', $order->customer->raw);
        self::assertSame('d28f47d0-4435-4604-9b76-70d129c20372', $order->customer->id);

        self::assertCount(1, $order->items);
        self::assertSame('SKU-AR', $order->items[0]->sku);
        self::assertSame('سماعات لاسلكية', $order->items[0]->name);
        self::assertSame('physical', $order->items[0]->type);
        self::assertSame(1, $order->items[0]->quantity);
        self::assertSame(250.0, $order->items[0]->unitPrice);
        self::assertSame(250.0, $order->items[0]->totalAmount);

        self::assertSame([], $order->installments);
        self::assertSame([], $order->fulfillments);
        self::assertSame([], $order->reversals);
        self::assertSame([], $order->voids);
        self::assertCount(3, $order->statusHistory);
        self::assertSame('Draft', $order->statusHistory[0]->fromStatus);
        self::assertSame('DecisionEvaluated', $order->statusHistory[0]->trigger);
        self::assertSame('Draft', $order->statusHistory[2]->fromStatus);
        self::assertSame('Declined', $order->statusHistory[2]->toStatus);
        self::assertSame('DecisionDeclined', $order->statusHistory[2]->trigger);
        self::assertNull($order->statusHistory[2]->metadata);

        $typed = get_object_vars($order);
        self::assertArrayNotHasKey('declinedReason', $typed);
        self::assertArrayNotHasKey('decisionGateTrace', $typed);
        self::assertArrayNotHasKey('score', $typed);
        foreach (['declinedCode', 'declinedReason', 'decisionGateTrace', 'decisionFeatures', 'score', 'merchant'] as $internal) {
            self::assertArrayNotHasKey($internal, $order->raw, $internal . ' is not part of the typed order');
        }
        self::assertSame('Declined', $order->raw['status']);
        self::assertSame('44d0220d-09a5-4c0e-9e08-288ca3f71f3c', $order->requestId);
    }

    public function testEnumsSentAsIntegersAreStillNormalised(): void
    {
        $data = self::fixture('order-detail.declined.json');
        $order = $data['data'];
        $order['status'] = 5;
        $order['channel'] = 2;
        $order['paymentType'] = 0;
        $order['statusHistory'][0]['toStatus'] = 12;
        $this->http->json(200, ['success' => true, 'uuid' => 'u', 'code' => 'SUCCESS', 'data' => $order]);

        $mapped = $this->client()->orders()->get('x');
        self::assertSame('Confirmed', $mapped->status);
        self::assertSame('QrCode', $mapped->channel);
        self::assertSame('PayByInstalments', $mapped->paymentType);
        self::assertSame('AwaitingCheckout', $mapped->statusHistory[0]->toStatus);
    }

    public function testInstallmentsAreNormalised(): void
    {
        $data = self::fixture('order-detail.declined.json');
        $order = $data['data'];
        $order['status'] = 'Confirmed';
        $order['installments'] = [
            ['sequence' => 1, 'dueDate' => '2026-10-01', 'amount' => 325.53, 'principal' => 325.53, 'profit' => 0, 'status' => 1, 'paidAmount' => 325.53, 'paidAt' => '2026-09-25T09:00:00Z', 'providerRef' => 'chg_1'],
            ['sequence' => 2, 'dueDate' => '2026-11-01', 'amount' => 325.52, 'status' => 'scheduled'],
        ];
        $this->http->json(200, ['success' => true, 'uuid' => 'u', 'code' => 'SUCCESS', 'data' => $order]);

        $mapped = $this->client()->orders()->get('x');
        self::assertSame('Confirmed', $mapped->status);
        self::assertSame('Paid', $mapped->installments[0]->status);
        self::assertSame(325.53, $mapped->installments[0]->paidAmount);
        self::assertSame('Scheduled', $mapped->installments[1]->status);
        self::assertSame(2, $mapped->installments[1]->sequence);
    }

    public function testGetByReferenceMapsTheRecordedFixture(): void
    {
        $this->http->queue(self::fixtureResponse('order-by-reference.json'));

        $order = $this->client()->orders()->getByReference(self::REFERENCE);

        $request = $this->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('/api/v1/merchant/orders/by-reference/' . self::REFERENCE, $request->path());
        self::assertSame(self::ORDER_ID, $order->id);
        self::assertSame(self::REFERENCE, $order->orderReferenceId);
        self::assertSame('Declined', $order->status);
        self::assertSame(250.0, $order->totalAmount);
        self::assertSame('سماعات لاسلكية', $order->items[0]->name);
        self::assertCount(3, $order->statusHistory);
        self::assertNotNull($order->customer);
        self::assertSame('Noura Al-Shammari', $order->customer->name);
        self::assertSame('22e61620-9158-4afd-ac79-a362a10ac7d5', $order->requestId);
    }

    public function testGetByReferenceEncodesEachSegmentAndKeepsSlashes(): void
    {
        self::assertSame('ORDER/2026/1', Orders::reference('ORDER/2026/1'));
        self::assertSame('a%20b/c%2Bd%23e/%D8%B7%D9%84%D8%A8', Orders::reference('a b/c+d#e/طلب'));
        self::assertSame('%3F%26%3D', Orders::reference('?&='));

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'orderReferenceId' => 'ORDER/2026/1 #7']));
        $this->client()->orders()->getByReference('ORDER/2026/1 #7');
        $request = $this->http->lastRequest();
        self::assertSame(self::SANDBOX_URL . '/api/v1/merchant/orders/by-reference/ORDER/2026/1%20%237', $request->url);
        self::assertSame([], $request->query());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('An order reference is required');
        $this->client()->orders()->getByReference(' ');
    }

    public function testGetByReferenceMapsNotFoundAndForbidden(): void
    {
        $orders = $this->client()->orders();

        $this->http->json(404, self::envelope('NOT_FOUND', null, false, message: 'Order not found'));
        try {
            $orders->getByReference('SOMEONE-ELSES-1');
            self::fail('expected NotFoundException');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->httpStatus);
            self::assertSame('NOT_FOUND', $exception->errorCode);
            self::assertSame('Order not found', $exception->getMessage());
        }

        $this->http->json(403, self::envelope('FORBIDDEN', null, false));
        $this->expectException(PermissionException::class);
        $orders->getByReference(self::REFERENCE);
    }

    public function testCaptureCancelRefundFulfill(): void
    {
        $orders = $this->client()->orders();

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'status' => 'Confirmed', 'confirmedAt' => '2026-09-25T09:00:00Z']));
        $capture = $orders->capture('o');
        self::assertSame('Confirmed', $capture->status);
        self::assertSame('2026-09-25T09:00:00Z', $capture->confirmedAt);
        self::assertSame('/api/v1/merchant/orders/o/capture', $this->http->lastRequest()->path());
        self::assertSame('', $this->http->lastRequest()->body);
        self::assertTrue($this->http->lastRequest()->hasHeader('Idempotency-Key'));

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'status' => 10]));
        self::assertSame('Voided', $orders->cancel('o')->status);
        self::assertSame('/api/v1/merchant/orders/o/cancel', $this->http->lastRequest()->path());

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'status' => 'PartiallyReversed', 'refundedAmount' => 300.0]));
        $refund = $orders->refund('o', ['amount' => '300.00', 'reason' => 'Customer return']);
        self::assertSame(300.0, $refund->refundedAmount);
        self::assertSame(['amount' => 300.0, 'reason' => 'Customer return'], $this->http->lastRequest()->json());

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'status' => 6]));
        $fulfil = $orders->fulfill('o');
        self::assertSame('FullyFulfilled', $fulfil->status);
        self::assertSame([], $this->http->lastRequest()->json());

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'o', 'status' => 7, 'fulfilledAmount' => 1200.0]));
        $partial = $orders->fulfill('o', ['shippedAmount' => 1200, 'shippingCompany' => 'Aramex', 'trackingNumber' => 'ARX123']);
        self::assertSame('PartiallyFulfilled', $partial->status);
        self::assertSame(1200.0, $partial->fulfilledAmount);
        self::assertSame(['shippedAmount' => 1200.0, 'shippingCompany' => 'Aramex', 'trackingNumber' => 'ARX123'], $this->http->lastRequest()->json());
    }

    public function testRefundAndFulfilAmountsAreCheckedLocally(): void
    {
        $orders = $this->client()->orders();
        try {
            $orders->refund('o', ['amount' => 0]);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be greater than zero', $exception->fieldMessage('Amount'));
        }
        try {
            $orders->fulfill('o', ['shippedAmount' => -1]);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must not be negative', $exception->fieldMessage('ShippedAmount'));
        }
        self::assertSame([], $this->http->requests);
    }

    public function testCounts(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 7, 'approved' => 1, 'authorised' => 2, 'captured' => 3, 'refunded' => 0, 'cancelled' => 1]));

        $counts = $this->client()->orders()->counts();

        self::assertSame(7, $counts->all);
        self::assertSame(2, $counts->authorised);
        self::assertSame(3, $counts->captured);
        self::assertSame(1, $counts->cancelled);
    }

    public function testContractReturnsBytesAndContentType(): void
    {
        $this->http->raw(200, '%PDF-1.4 bytes', [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="contract-42.pdf"',
            'X-Request-Id' => 'pdf-req',
        ]);

        $contract = $this->client()->orders()->contract('42');

        self::assertSame('%PDF-1.4 bytes', $contract->bytes);
        self::assertSame('application/pdf', $contract->contentType);
        self::assertSame('contract-42.pdf', $contract->fileName);
        self::assertSame('pdf-req', $contract->requestId);
        self::assertSame('application/pdf, application/json;q=0.9', $this->http->lastRequest()->header('Accept'));

        $this->http->json(404, self::envelope('NOT_FOUND', null, false, message: 'Order not found'));
        $this->expectException(NotFoundException::class);
        $this->client()->orders()->contract('missing');
    }

    public function testIdsAreRequiredAndEncoded(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'a/b', 'status' => 1]));
        $this->client()->orders()->capture('a/b');
        self::assertSame('/api/v1/merchant/orders/a%2Fb/capture', $this->http->lastRequest()->path());

        $this->expectException(ConfigurationException::class);
        $this->client()->orders()->get(' ');
    }
}
