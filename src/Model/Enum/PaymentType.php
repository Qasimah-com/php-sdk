<?php

declare(strict_types=1);

namespace Qasimha\Model\Enum;

final class PaymentType
{
    public const PAY_BY_INSTALMENTS = 'PayByInstalments';
    public const PAY_NOW = 'PayNow';
    public const PAY_NEXT_MONTH = 'PayNextMonth';
    public const PAY_IN_FULL = 'PayInFull';

    public const NAMES = [
        0 => self::PAY_BY_INSTALMENTS,
        1 => self::PAY_NOW,
        2 => self::PAY_NEXT_MONTH,
        3 => self::PAY_IN_FULL,
    ];

    /** The request-side spelling accepted by the checkout endpoints. */
    public const REQUEST_VALUES = ['pay_by_instalments', 'pay_now', 'pay_next_month', 'pay_in_full'];

    private function __construct()
    {
    }

    public static function normalize(mixed $value): ?string
    {
        return EnumNormalizer::normalize(self::NAMES, $value);
    }
}
