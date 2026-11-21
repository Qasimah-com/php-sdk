<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Model\Enum\InstallmentItemStatus;
use Qasimha\Model\Enum\OrderChannel;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Enum\PaymentType;

final class EnumNormalisationTest extends TestCase
{
    public function testOrderStatusFromIntegersAndStrings(): void
    {
        self::assertSame('Draft', OrderStatus::normalize(0));
        self::assertSame('Declined', OrderStatus::normalize(3));
        self::assertSame('Confirmed', OrderStatus::normalize(5));
        self::assertSame('WrittenOff', OrderStatus::normalize(15));
        self::assertSame('Declined', OrderStatus::normalize('3'));
        self::assertSame('Approved', OrderStatus::normalize(2.0));
        self::assertSame('Confirmed', OrderStatus::normalize('confirmed'));
        self::assertSame('AwaitingCheckout', OrderStatus::normalize('AwaitingCheckout'));
        self::assertNull(OrderStatus::normalize(null));
    }

    public function testUnknownValuesPassThroughAsStrings(): void
    {
        self::assertSame('99', OrderStatus::normalize(99));
        self::assertSame('Reinstated', OrderStatus::normalize('Reinstated'));
        self::assertSame('7', OrderChannel::normalize(7));
    }

    public function testOtherEnums(): void
    {
        self::assertSame('Online', OrderChannel::normalize(0));
        self::assertSame('InStore', OrderChannel::normalize(1));
        self::assertSame('QrCode', OrderChannel::normalize('qrcode'));
        self::assertSame('PayByInstalments', PaymentType::normalize(0));
        self::assertSame('PayInFull', PaymentType::normalize(3));
        self::assertSame('Scheduled', InstallmentItemStatus::normalize(0));
        self::assertSame('Paid', InstallmentItemStatus::normalize(1));
        self::assertSame('Waived', InstallmentItemStatus::normalize('waived'));
    }
}
