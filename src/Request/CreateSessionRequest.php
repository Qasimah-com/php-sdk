<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Model\Enum\PaymentType;
use Qasimha\Money;

final class CreateSessionRequest
{
    public const DEFAULT_INSTALMENTS = 4;

    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /**
     * `paymentType` is deprecated: the API ignores it, and it is sent only when given.
     *
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();

        $orderReferenceId = $validator->requiredString($input, 'orderReferenceId', 'OrderReferenceId', 255);
        $total = $validator->money($input, 'totalAmount', 'TotalAmount', true);
        $tax = $validator->money($input, 'taxAmount', 'TaxAmount', false);
        $shipping = $validator->money($input, 'shippingAmount', 'ShippingAmount', false);
        $discount = $validator->money($input, 'discountAmount', 'DiscountAmount', false);
        $currency = $validator->optionalString($input, 'currencyCode', 'CurrencyCode', 3) ?? 'SAR';
        $country = $validator->optionalString($input, 'countryCode', 'CountryCode', 2) ?? 'SA';
        $description = $validator->optionalString($input, 'description', 'Description', 1000);
        $paymentType = $validator->oneOf(
            $input,
            'paymentType',
            'PaymentType',
            PaymentType::REQUEST_VALUES,
            null
        );
        $language = $validator->oneOf($input, 'language', 'Language', ['ar', 'en'], null);
        $instalments = $validator->positiveInt($input, 'instalments', 'Instalments', false, self::DEFAULT_INSTALMENTS);
        $basket = Basket::fromInput($input, $validator);
        $consumer = Consumer::normalize($input, $validator, false);
        $shippingAddress = $validator->requiredObject($input, 'shippingAddress', 'ShippingAddress');
        $billingAddress = $validator->optionalObject($input, 'billingAddress', 'BillingAddress');
        $riskAssessment = $validator->optionalObject($input, 'riskAssessment', 'RiskAssessment');
        $merchantUrl = MerchantUrl::normalize($input, $validator);

        if (
            $total !== null && $tax !== null && $shipping !== null && $discount !== null
            && $basket->sumHalalas !== null
        ) {
            $expected = $basket->sumHalalas + $tax + $shipping - $discount;
            if ($expected !== $total) {
                $validator->error('TotalAmount', sprintf(
                    'must equal Σ items.totalAmount + taxAmount + shippingAmount − discountAmount '
                    . '(expected %s, got %s)',
                    Money::format($expected),
                    Money::format($total)
                ));
            }
        }
        $validator->throwIfErrors();

        $body = $input;
        unset($body['merchantId'], $body['decisionFeatures']);
        $body['orderReferenceId'] = $orderReferenceId;
        $body['totalAmount'] = Money::toAmount((int) $total);
        $body['taxAmount'] = Money::toAmount((int) $tax);
        $body['shippingAmount'] = Money::toAmount((int) $shipping);
        $body['discountAmount'] = Money::toAmount((int) $discount);
        $body['currencyCode'] = $currency;
        $body['countryCode'] = $country;
        $body['description'] = $description;
        if ($paymentType !== null) {
            $body['paymentType'] = $paymentType;
        } else {
            unset($body['paymentType']);
        }
        if ($language !== null) {
            $body['language'] = $language;
        } else {
            unset($body['language']);
        }
        $body['instalments'] = $instalments;
        $body['items'] = $basket->items;
        $body['consumer'] = $consumer;
        $body['shippingAddress'] = $shippingAddress;
        $body['billingAddress'] = $billingAddress;
        $body['riskAssessment'] = $riskAssessment;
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
