<?php

declare(strict_types=1);

namespace Qasimha\Webhook;

final class EventType
{
    public const ORDER_CONFIRMED = 'order.confirmed';
    public const ORDER_DECLINED = 'order.declined';
    public const ORDER_FULFILLED = 'order.fulfilled';
    public const ORDER_PARTIALLY_FULFILLED = 'order.partially_fulfilled';
    public const ORDER_REFUNDED = 'order.refunded';
    public const ORDER_PARTIALLY_REFUNDED = 'order.partially_refunded';
    public const ORDER_VOIDED = 'order.voided';
    public const ORDER_CANCELLED = 'order.cancelled';
    public const ORDER_EXPIRED = 'order.expired';
    public const CHECKOUT_LINK_EXPIRED = 'checkout_link.expired';

    /** Sent by ping(); not a subscription. */
    public const PING = 'ping';

    /** The pre-endpoint name of ORDER_CONFIRMED; accepted as a subscription alias for one release. */
    public const ORDER_COMPLETED = 'order.completed';

    public const ALL = [
        self::ORDER_CONFIRMED,
        self::ORDER_DECLINED,
        self::ORDER_FULFILLED,
        self::ORDER_PARTIALLY_FULFILLED,
        self::ORDER_REFUNDED,
        self::ORDER_PARTIALLY_REFUNDED,
        self::ORDER_VOIDED,
        self::ORDER_CANCELLED,
        self::ORDER_EXPIRED,
        self::CHECKOUT_LINK_EXPIRED,
    ];

    private function __construct()
    {
    }

    /** The canonical name of a subscription entry, or null when it is not an event a merchant can subscribe to. */
    public static function normalize(string $value): ?string
    {
        $name = strtolower(trim($value));
        if ($name === self::ORDER_COMPLETED) {
            return self::ORDER_CONFIRMED;
        }

        return in_array($name, self::ALL, true) ? $name : null;
    }
}
