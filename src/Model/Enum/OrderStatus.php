<?php

declare(strict_types=1);

namespace Qasimha\Model\Enum;

final class OrderStatus
{
    public const DRAFT = 'Draft';
    public const NEW = 'New';
    public const APPROVED = 'Approved';
    public const DECLINED = 'Declined';
    public const EXPIRED = 'Expired';
    public const CONFIRMED = 'Confirmed';
    public const FULLY_FULFILLED = 'FullyFulfilled';
    public const PARTIALLY_FULFILLED = 'PartiallyFulfilled';
    public const FULLY_REVERSED = 'FullyReversed';
    public const PARTIALLY_REVERSED = 'PartiallyReversed';
    public const VOIDED = 'Voided';
    public const UPDATED = 'Updated';
    public const AWAITING_CHECKOUT = 'AwaitingCheckout';
    public const CANCELLED = 'Cancelled';
    public const SETTLED = 'Settled';
    public const WRITTEN_OFF = 'WrittenOff';

    public const NAMES = [
        0 => self::DRAFT,
        1 => self::NEW,
        2 => self::APPROVED,
        3 => self::DECLINED,
        4 => self::EXPIRED,
        5 => self::CONFIRMED,
        6 => self::FULLY_FULFILLED,
        7 => self::PARTIALLY_FULFILLED,
        8 => self::FULLY_REVERSED,
        9 => self::PARTIALLY_REVERSED,
        10 => self::VOIDED,
        11 => self::UPDATED,
        12 => self::AWAITING_CHECKOUT,
        13 => self::CANCELLED,
        14 => self::SETTLED,
        15 => self::WRITTEN_OFF,
    ];

    private function __construct()
    {
    }

    public static function normalize(mixed $value): ?string
    {
        return EnumNormalizer::normalize(self::NAMES, $value);
    }
}
