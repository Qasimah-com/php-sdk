<?php

declare(strict_types=1);

namespace Qasimha\Model\Enum;

final class OrderChannel
{
    public const ONLINE = 'Online';
    public const IN_STORE = 'InStore';
    public const QR_CODE = 'QrCode';

    public const NAMES = [
        0 => self::ONLINE,
        1 => self::IN_STORE,
        2 => self::QR_CODE,
    ];

    private function __construct()
    {
    }

    public static function normalize(mixed $value): ?string
    {
        return EnumNormalizer::normalize(self::NAMES, $value);
    }
}
