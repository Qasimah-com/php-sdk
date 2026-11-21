<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\PermissionException;
use Qasimha\Tests\Support\SdkTestCase;

final class SettlementsTest extends SdkTestCase
{
    public function testListIsAPageOfSettlements(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', [
            'data' => [[
                'id' => 'stl-1', 'providerSettlementId' => 'psp-1', 'amount' => 4500.25, 'currencyCode' => 'SAR',
                'settledAt' => '2026-09-20T00:00:00Z', 'status' => 'Paid', 'orderCount' => 12,
            ]],
            'pagination' => ['totalItems' => 1, 'page' => 1, 'pageSize' => 20, 'totalPages' => 1],
        ]));

        $page = $this->client()->settlements()->list(['page' => 1, 'pageSize' => 20]);

        self::assertSame(['page' => '1', 'pageSize' => '20'], $this->http->lastRequest()->query());
        self::assertCount(1, $page->items);
        self::assertSame('stl-1', $page->items[0]->id);
        self::assertSame(4500.25, $page->items[0]->amount);
        self::assertSame(12, $page->items[0]->orderCount);
        self::assertSame('Paid', $page->items[0]->status);
        self::assertSame(20, $page->pagination->pageSize);
    }

    public function testOverviewIsTypedWherePossibleAndRawOtherwise(): void
    {
        $this->http->json(200, self::envelope('SUCCESS', [
            'totalSettled' => 120000.5, 'count' => 9, 'lastSettlement' => ['id' => 'stl-9', 'amount' => 900.0],
            'settlementCycle' => 'Weekly', 'settlementModel' => 'Net', 'minimumSettlementAmount' => 500.0,
            'remainingForNextSettlement' => 250.75, 'notPaidYet' => 1234.5,
        ]));

        $overview = $this->client()->settlements()->overview();

        self::assertSame(120000.5, $overview->totalSettled);
        self::assertSame(9, $overview->count);
        self::assertSame('stl-9', $overview->lastSettlement['id'] ?? null);
        self::assertSame('Weekly', $overview->settlementCycle);
        self::assertSame(250.75, $overview->remainingForNextSettlement);
        self::assertSame(1234.5, $overview->raw['notPaidYet']);
    }

    public function testMissingScopeIsAPermissionError(): void
    {
        $this->http->raw(403, '', ['WWW-Authenticate' => 'ApiKey realm="merchant-api"']);
        try {
            $this->client()->settlements()->overview();
            self::fail('expected PermissionException');
        } catch (PermissionException $exception) {
            self::assertSame(403, $exception->httpStatus);
            self::assertNull($exception->errorCode);
            self::assertNull($exception->envelope);
            self::assertStringContainsString('scope', $exception->getMessage());
        }

        $this->http->json(403, self::envelope('FORBIDDEN', null, false, message: 'Missing scope settlements:read'));
        try {
            $this->client()->settlements()->list();
            self::fail('expected PermissionException');
        } catch (PermissionException $exception) {
            self::assertSame('FORBIDDEN', $exception->errorCode);
            self::assertSame('Missing scope settlements:read', $exception->getMessage());
        }
    }
}
