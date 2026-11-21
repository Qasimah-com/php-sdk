<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Util\Uuid;

final class UuidTest extends TestCase
{
    public function testGeneratesVersionFourVariantOneIdentifiers(): void
    {
        $seen = [];
        for ($i = 0; $i < 200; $i++) {
            $uuid = Uuid::v4();
            self::assertTrue(Uuid::isValid($uuid), $uuid);
            self::assertArrayNotHasKey($uuid, $seen);
            $seen[$uuid] = true;
        }
    }

    public function testRejectsOtherShapes(): void
    {
        self::assertFalse(Uuid::isValid('not-a-uuid'));
        self::assertFalse(Uuid::isValid('9a2e6c4b-1111-1c2d-8a1f-000000000001'));
    }
}
