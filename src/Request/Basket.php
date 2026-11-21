<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Money;

final class Basket
{
    /** @param list<array<string, mixed>> $items */
    private function __construct(public readonly array $items, public readonly ?int $sumHalalas)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromInput(
        array $input,
        Validator $validator,
        string $key = 'items',
        string $field = 'Items'
    ): self {
        $raw = $input[$key] ?? null;
        if (!is_array($raw) || $raw === []) {
            $validator->error($field, 'must contain at least one item');

            return new self([], null);
        }

        $items = [];
        $sum = 0;
        $complete = true;
        $index = 0;
        foreach ($raw as $entry) {
            $prefix = sprintf('%s[%d].', $field, $index++);
            if (!is_array($entry)) {
                $validator->error(rtrim($prefix, '.'), 'must be an object');
                $complete = false;
                continue;
            }
            $item = Validator::assoc($entry);
            $normalized = self::item($item, $prefix, $validator);
            if ($normalized === null) {
                $complete = false;
                continue;
            }
            [$body, $totalHalalas] = $normalized;
            $items[] = $body;
            $sum += $totalHalalas;
        }

        return new self($items, $complete ? $sum : null);
    }

    /**
     * @param array<string, mixed> $item
     * @return array{0: array<string, mixed>, 1: int}|null
     */
    private static function item(array $item, string $prefix, Validator $validator): ?array
    {
        $referenceId = $validator->requiredString($item, 'referenceId', $prefix . 'ReferenceId', 255);
        $name = $validator->requiredString($item, 'name', $prefix . 'Name', 500);
        $type = $validator->optionalString($item, 'type', $prefix . 'Type', 50);
        if ($type !== null && trim($type) === '') {
            $validator->error($prefix . 'Type', 'must not be blank');
        }
        $sku = $validator->optionalString($item, 'sku', $prefix . 'Sku', 255);
        $quantity = $validator->positiveInt($item, 'quantity', $prefix . 'Quantity', true);
        $unitPrice = $validator->money($item, 'unitPrice', $prefix . 'UnitPrice', true);
        $total = $validator->money($item, 'totalAmount', $prefix . 'TotalAmount', true);
        $tax = $validator->money($item, 'taxAmount', $prefix . 'TaxAmount', false);
        $discount = $validator->money($item, 'discountAmount', $prefix . 'DiscountAmount', false);
        $imageUrl = $validator->optionalString($item, 'imageUrl', $prefix . 'ImageUrl', 2048);

        if (
            $referenceId === null || $name === null || $quantity === null
            || $unitPrice === null || $total === null || $tax === null || $discount === null
        ) {
            return null;
        }

        $expected = $quantity * $unitPrice - $discount;
        if ($expected !== $total) {
            $validator->error($prefix . 'TotalAmount', sprintf(
                'must equal quantity × unitPrice − discountAmount (expected %s, got %s)',
                Money::format($expected),
                Money::format($total)
            ));

            return null;
        }

        $body = $item;
        $body['referenceId'] = $referenceId;
        $body['name'] = $name;
        $body['type'] = $type;
        $body['sku'] = $sku;
        $body['quantity'] = $quantity;
        $body['unitPrice'] = Money::toAmount($unitPrice);
        $body['totalAmount'] = Money::toAmount($total);
        $body['taxAmount'] = Money::toAmount($tax);
        $body['discountAmount'] = Money::toAmount($discount);
        $body['imageUrl'] = $imageUrl;

        return [$body, $total];
    }
}
