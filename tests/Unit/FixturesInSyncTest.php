<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FixturesInSyncTest extends TestCase
{
    private const CONTRACT_FIXTURES = __DIR__ . '/../../../../contract/fixtures';

    /** The local copies exist so the package tests stand alone; they must not drift from the contract. */
    public function testLocalFixturesMatchTheContractSnapshot(): void
    {
        if (!is_dir(self::CONTRACT_FIXTURES)) {
            self::markTestSkipped('Not running inside the integrations tree');
        }
        $names = [
            'orders-list.json',
            'order-detail.declined.json',
            'order-by-reference.json',
            'webhook-signature.json',
            'webhook-endpoint-create.json',
            'webhook-endpoint-list.json',
            'webhook-endpoint-get.json',
            'webhook-endpoint-update.json',
            'webhook-endpoint-delete.json',
            'webhook-endpoint-rotate-secret.json',
            'webhook-endpoint-ping.json',
            'webhook-endpoint-deliveries.json',
            'webhook-endpoint-replay.json',
            'widget-plans.json',
        ];
        foreach ($names as $name) {
            self::assertSame(
                file_get_contents(self::CONTRACT_FIXTURES . '/' . $name),
                file_get_contents(__DIR__ . '/../fixtures/' . $name),
                $name . ' differs from the contract fixture'
            );
        }
    }
}
