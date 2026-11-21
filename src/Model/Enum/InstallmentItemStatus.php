<?php

declare(strict_types=1);

namespace Qasimha\Model\Enum;

final class InstallmentItemStatus
{
    public const SCHEDULED = 'Scheduled';
    public const PAID = 'Paid';
    public const LATE = 'Late';
    public const REVERSED = 'Reversed';
    public const WAIVED = 'Waived';

    public const NAMES = [
        0 => self::SCHEDULED,
        1 => self::PAID,
        2 => self::LATE,
        3 => self::REVERSED,
        4 => self::WAIVED,
    ];

    private function __construct()
    {
    }

    public static function normalize(mixed $value): ?string
    {
        return EnumNormalizer::normalize(self::NAMES, $value);
    }
}
