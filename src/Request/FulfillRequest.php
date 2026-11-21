<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Money;

final class FulfillRequest
{
    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();
        $shipped = $validator->money($input, 'shippedAmount', 'ShippedAmount', false, null);
        $company = $validator->optionalString($input, 'shippingCompany', 'ShippingCompany', 200);
        $trackingNumber = $validator->optionalString($input, 'trackingNumber', 'TrackingNumber', 200);
        $trackingUrl = $validator->optionalString($input, 'trackingUrl', 'TrackingUrl', 2048);
        $validator->throwIfErrors();

        $body = [];
        if ($shipped !== null) {
            $body['shippedAmount'] = Money::toAmount($shipped);
        }
        if ($company !== null) {
            $body['shippingCompany'] = $company;
        }
        if ($trackingNumber !== null) {
            $body['trackingNumber'] = $trackingNumber;
        }
        if ($trackingUrl !== null) {
            $body['trackingUrl'] = $trackingUrl;
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }
}
