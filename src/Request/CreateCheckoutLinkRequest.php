<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Money;

final class CreateCheckoutLinkRequest
{
    public const CHANNEL_LINK = 'Link';
    public const CHANNEL_QR = 'Qr';

    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();

        $hasItems = is_array($input['items'] ?? null) && $input['items'] !== [];
        $amount = $validator->money($input, 'amount', 'Amount', !$hasItems, null, false);
        $channels = [self::CHANNEL_LINK, self::CHANNEL_QR];
        $channel = $validator->oneOf($input, 'channel', 'Channel', $channels, self::CHANNEL_LINK);
        $phone = $validator->optionalString($input, 'phone', 'Phone', 20);
        if ($channel === self::CHANNEL_LINK && $phone === null) {
            $validator->error('Phone', 'is required when channel is Link');
        }
        $language = $validator->oneOf($input, 'language', 'Language', ['ar', 'en'], null);
        $orderReferenceId = $validator->optionalString($input, 'orderReferenceId', 'OrderReferenceId', 255);
        $ejarContractNumber = $validator->optionalString($input, 'ejarContractNumber', 'EjarContractNumber', 50);
        $items = self::items($input, $validator);
        $merchantUrl = MerchantUrl::normalize($input, $validator);
        $validator->throwIfErrors();

        $body = $input;
        $body['amount'] = $amount === null ? null : Money::toAmount($amount);
        $body['channel'] = $channel;
        $body['phone'] = $phone;
        $body['language'] = $language;
        $body['orderReferenceId'] = $orderReferenceId;
        $body['ejarContractNumber'] = $ejarContractNumber;
        $body['items'] = $items;
        $body['merchantUrl'] = $merchantUrl;
        $optionals = ['amount', 'phone', 'language', 'orderReferenceId', 'ejarContractNumber', 'items', 'merchantUrl'];
        foreach ($optionals as $optional) {
            if ($body[$optional] === null) {
                unset($body[$optional]);
            }
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>|null
     */
    private static function items(array $input, Validator $validator): ?array
    {
        $raw = $input['items'] ?? null;
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            $validator->error('Items', 'must be a list of items');

            return null;
        }
        $items = [];
        $index = 0;
        foreach ($raw as $entry) {
            $prefix = sprintf('Items[%d].', $index++);
            if (!is_array($entry)) {
                $validator->error(rtrim($prefix, '.'), 'must be an object');
                continue;
            }
            $item = Validator::assoc($entry);
            $body = $item;
            $body['name'] = $validator->requiredString($item, 'name', $prefix . 'Name', 500);
            $body['sku'] = $validator->optionalString($item, 'sku', $prefix . 'Sku', 255);
            $body['quantity'] = $validator->positiveInt($item, 'quantity', $prefix . 'Quantity', true);
            $unitPrice = $validator->money($item, 'unitPrice', $prefix . 'UnitPrice', true);
            $body['unitPrice'] = $unitPrice === null ? null : Money::toAmount($unitPrice);
            $body['imageUrl'] = $validator->optionalString($item, 'imageUrl', $prefix . 'ImageUrl', 2048);
            $items[] = $body;
        }

        return $items;
    }
}
