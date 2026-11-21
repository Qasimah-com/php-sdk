<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Money;

final class CreateQrSessionRequest
{
    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();

        $orderReferenceId = $validator->requiredString($input, 'orderReferenceId', 'OrderReferenceId', 255);
        $total = $validator->money($input, 'totalAmount', 'TotalAmount', true);
        $currency = $validator->optionalString($input, 'currencyCode', 'CurrencyCode', 3) ?? 'SAR';
        $country = $validator->optionalString($input, 'countryCode', 'CountryCode', 2) ?? 'SA';
        $language = $validator->oneOf($input, 'language', 'Language', ['ar', 'en'], null);
        $basket = Basket::fromInput($input, $validator);
        $merchantUrl = MerchantUrl::normalize($input, $validator);

        if ($total !== null && $basket->sumHalalas !== null && $basket->sumHalalas !== $total) {
            $validator->error('TotalAmount', sprintf(
                'must equal Σ items.totalAmount (expected %s, got %s)',
                Money::format($basket->sumHalalas),
                Money::format($total)
            ));
        }
        $validator->throwIfErrors();

        $body = $input;
        unset($body['merchantId'], $body['decisionFeatures']);
        $body['orderReferenceId'] = $orderReferenceId;
        $body['totalAmount'] = Money::toAmount((int) $total);
        $body['currencyCode'] = $currency;
        $body['countryCode'] = $country;
        if ($language !== null) {
            $body['language'] = $language;
        } else {
            unset($body['language']);
        }
        $body['items'] = $basket->items;
        if ($merchantUrl !== null) {
            $body['merchantUrl'] = $merchantUrl;
        } else {
            unset($body['merchantUrl']);
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }
}
