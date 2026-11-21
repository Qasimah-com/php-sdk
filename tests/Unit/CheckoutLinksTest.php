<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\ConflictException;
use Qasimha\Exception\ValidationException;
use Qasimha\Tests\Support\SdkTestCase;

final class CheckoutLinksTest extends SdkTestCase
{
    public function testLinkChannelNeedsAPhone(): void
    {
        try {
            $this->client()->checkoutLinks()->create(['amount' => 250.00, 'channel' => 'Link']);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('is required when channel is Link', $exception->fieldMessage('Phone'));
        }
        self::assertSame([], $this->http->requests);
    }

    public function testCreateReturnsTheLink(): void
    {
        $this->http->json(201, self::envelope('LINK_CREATED', [
            'id' => 'lnk-1', 'url' => 'https://checkout.example/pay/lnk-1', 'channel' => 'Link', 'amount' => 250.0,
            'currency' => 'SAR', 'phone' => '+966512349999', 'language' => 'ar', 'orderReferenceId' => 'ORD-1',
            'ejarContractNumber' => null, 'items' => [['name' => 'Chair', 'sku' => 'C1', 'quantity' => 1, 'unitPrice' => 250.0, 'total' => 250.0, 'imageUrl' => null]],
            'status' => 'AwaitingCheckout', 'expiresAt' => '2026-09-25T11:00:00Z',
        ]));

        $link = $this->client()->checkoutLinks()->create([
            'amount' => '250.00', 'channel' => 'link', 'phone' => '+966512349999', 'language' => 'ar',
            'orderReferenceId' => 'ORD-1', 'items' => [['name' => 'Chair', 'sku' => 'C1', 'quantity' => 1, 'unitPrice' => 250]],
        ]);

        self::assertSame('lnk-1', $link->id);
        self::assertSame('https://checkout.example/pay/lnk-1', $link->url);
        self::assertSame('AwaitingCheckout', $link->status);
        self::assertSame(250.0, $link->amount);
        self::assertSame('2026-09-25T11:00:00Z', $link->expiresAt);
        self::assertSame('Chair', $link->items[0]['name']);
        self::assertNull($link->completed);

        $body = $this->http->lastRequest()->json();
        self::assertSame('Link', $body['channel']);
        self::assertSame(250.0, $body['amount']);
        self::assertSame(250.0, $body['items'][0]['unitPrice']);
        self::assertSame('/api/v1/merchant/checkout-links', $this->http->lastRequest()->path());
    }

    public function testQrChannelNeedsNoPhoneAndDropsEmptyOptionals(): void
    {
        $this->http->json(201, self::envelope('LINK_CREATED', ['id' => 'lnk-2', 'url' => 'https://checkout.example/pay/lnk-2']));

        $this->client()->checkoutLinks()->create(['amount' => 18000, 'channel' => 'Qr', 'ejarContractNumber' => 'EJ-2026-000123']);

        $body = $this->http->lastRequest()->json();
        self::assertSame(['amount' => 18000.0, 'channel' => 'Qr', 'ejarContractNumber' => 'EJ-2026-000123'], $body);
    }

    public function testChannelDefaultsToLink(): void
    {
        $this->http->json(201, self::envelope('LINK_CREATED', ['id' => 'lnk-3', 'url' => 'https://checkout.example/pay/lnk-3']));

        $this->client()->checkoutLinks()->create(['amount' => 250.00, 'phone' => '+966512349999']);

        self::assertSame('Link', $this->http->lastRequest()->json()['channel']);
    }

    public function testAmountIsLeftOutWhenItemsAreGiven(): void
    {
        $this->http->json(201, self::envelope('LINK_CREATED', ['id' => 'lnk-4', 'url' => 'https://checkout.example/pay/lnk-4']));

        $this->client()->checkoutLinks()->create([
            'channel' => 'Qr', 'items' => [['name' => 'Chair', 'quantity' => 2, 'unitPrice' => 125]],
        ]);

        $body = $this->http->lastRequest()->json();
        self::assertArrayNotHasKey('amount', $body);
        self::assertSame(125.0, $body['items'][0]['unitPrice']);
    }

    public function testAmountIsRequiredWithoutItems(): void
    {
        foreach ([['channel' => 'Qr'], ['channel' => 'Qr', 'items' => []]] as $input) {
            try {
                $this->client()->checkoutLinks()->create($input);
                self::fail('expected ValidationException');
            } catch (ValidationException $exception) {
                self::assertSame('is required', $exception->fieldMessage('Amount'));
            }
        }
        self::assertSame([], $this->http->requests);
    }

    public function testAmountIsStillCheckedWhenGivenWithItems(): void
    {
        try {
            $this->client()->checkoutLinks()->create([
                'amount' => 0, 'channel' => 'Qr', 'items' => [['name' => 'Chair', 'quantity' => 1, 'unitPrice' => 250]],
            ]);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be greater than zero', $exception->fieldMessage('Amount'));
        }
        self::assertSame([], $this->http->requests);
    }

    public function testEjarContractNumberIsAtMostFiftyCharacters(): void
    {
        $this->http->json(201, self::envelope('LINK_CREATED', ['id' => 'lnk-5', 'url' => 'https://checkout.example/pay/lnk-5']));
        $this->client()->checkoutLinks()->create([
            'amount' => 18000, 'channel' => 'Qr', 'ejarContractNumber' => str_repeat('7', 50),
        ]);
        self::assertSame(str_repeat('7', 50), $this->http->lastRequest()->json()['ejarContractNumber']);

        try {
            $this->client()->checkoutLinks()->create([
                'amount' => 18000, 'channel' => 'Qr', 'ejarContractNumber' => str_repeat('7', 51),
            ]);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be at most 50 characters', $exception->fieldMessage('EjarContractNumber'));
        }
        self::assertCount(1, $this->http->requests);
    }

    public function testListGetAndCancel(): void
    {
        $links = $this->client()->checkoutLinks();

        $this->http->json(200, self::envelope('SUCCESS', ['items' => [
            ['id' => 'a', 'status' => 'Expired', 'waiting' => false, 'phone' => '+9665*****99'],
            ['id' => 'b', 'status' => 'AwaitingCheckout', 'waiting' => true],
        ]]));
        $list = $links->list();
        self::assertCount(2, $list);
        self::assertSame('a', $list[0]->id);
        self::assertFalse($list[0]->waiting);
        self::assertSame('+9665*****99', $list[0]->phone);
        self::assertTrue($list[1]->waiting);

        $this->http->json(200, self::envelope('SUCCESS', [
            'id' => 'b', 'orderReferenceId' => 'LINK-20260925-ABCDEF', 'amount' => 250.0, 'currency' => 'SAR',
            'channel' => 'Qr', 'status' => 'Confirmed', 'decisionStatus' => 'APPROVED', 'completed' => true, 'declined' => false,
            'createdAt' => '2026-09-25T09:00:00Z', 'expiresAt' => '2026-09-25T11:00:00Z',
        ]));
        $link = $links->get('b');
        self::assertSame('/api/v1/merchant/checkout-links/b', $this->http->lastRequest()->path());
        self::assertTrue($link->completed);
        self::assertFalse($link->declined);
        self::assertSame('APPROVED', $link->decisionStatus);
        self::assertNull($link->url);

        $this->http->json(200, self::envelope('SUCCESS', ['id' => 'b', 'status' => 'Cancelled']));
        $cancelled = $links->cancel('b');
        self::assertSame('Cancelled', $cancelled->status);
        self::assertSame('/api/v1/merchant/checkout-links/b/cancel', $this->http->lastRequest()->path());

        $this->http->json(200, self::envelope('SUCCESS', null));
        self::assertSame('b', $links->cancel('b')->id);

        $this->http->json(409, self::envelope('NOT_OPEN', null, false, message: 'Link is no longer open'));
        try {
            $links->cancel('b');
            self::fail('expected ConflictException');
        } catch (ConflictException $exception) {
            self::assertSame('NOT_OPEN', $exception->errorCode);
            self::assertSame('Link is no longer open', $exception->getMessage());
        }
    }
}
