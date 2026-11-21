<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Exception\ApiException;
use Qasimha\Model\Enum\OrderChannel;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Enum\PaymentType;
use Qasimha\Util\Arr;

final class Order
{
    /**
     * @param list<OrderItem> $items
     * @param list<Installment> $installments
     * @param list<Fulfillment> $fulfillments
     * @param list<Reversal> $reversals
     * @param list<OrderVoid> $voids
     * @param list<StatusChange> $statusHistory
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $orderReferenceId,
        public readonly ?string $status,
        public readonly ?string $paymentType,
        public readonly ?string $channel,
        public readonly ?string $checkoutChannel,
        public readonly ?float $totalAmount,
        public readonly ?float $taxAmount,
        public readonly ?float $shippingAmount,
        public readonly ?float $discountAmount,
        public readonly ?string $currencyCode,
        public readonly ?string $countryCode,
        public readonly ?string $description,
        public readonly ?int $instalments,
        public readonly ?float $downPaymentAmount,
        public readonly ?float $approvedAmount,
        public readonly ?float $capturedAmount,
        public readonly ?float $fulfilledAmount,
        public readonly ?float $refundedAmount,
        public readonly ?float $refundableAmount,
        public readonly ?float $collectedAmount,
        public readonly ?float $voidedAmount,
        public readonly ?float $reversedAmount,
        public readonly ?string $paymentUrl,
        public readonly ?string $providerSessionId,
        public readonly ?string $providerOrderId,
        public readonly ?string $createdAt,
        public readonly ?string $confirmedAt,
        public readonly ?string $fulfilledAt,
        public readonly ?string $voidedAt,
        public readonly ?string $reversedAt,
        public readonly ?string $settledAt,
        public readonly ?string $checkoutExpiresAt,
        public readonly ?string $expiresAt,
        public readonly ?string $ejarContractNumber,
        public readonly ?string $notificationLanguage,
        public readonly ?string $contractNumber,
        public readonly ?Customer $customer,
        public readonly array $items,
        public readonly array $installments,
        public readonly array $fulfillments,
        public readonly array $reversals,
        public readonly array $voids,
        public readonly array $statusHistory,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        $id = Arr::string($data, 'id');
        if ($id === null || $id === '') {
            throw new ApiException('The order response carries no id', null, null, $requestId);
        }
        $customer = Arr::array($data, 'customer');

        return new self(
            $id,
            Arr::string($data, 'orderReferenceId'),
            OrderStatus::normalize(Arr::mixed($data, 'status')),
            PaymentType::normalize(Arr::mixed($data, 'paymentType')),
            OrderChannel::normalize(Arr::mixed($data, 'channel')),
            Arr::string($data, 'checkoutChannel'),
            Arr::float($data, 'totalAmount'),
            Arr::float($data, 'taxAmount'),
            Arr::float($data, 'shippingAmount'),
            Arr::float($data, 'discountAmount'),
            Arr::string($data, 'currencyCode'),
            Arr::string($data, 'countryCode'),
            Arr::string($data, 'description'),
            Arr::int($data, 'instalments'),
            Arr::float($data, 'downPaymentAmount'),
            Arr::float($data, 'approvedAmount'),
            Arr::float($data, 'capturedAmount'),
            Arr::float($data, 'fulfilledAmount'),
            Arr::float($data, 'refundedAmount'),
            Arr::float($data, 'refundableAmount'),
            Arr::float($data, 'collectedAmount'),
            Arr::float($data, 'voidedAmount'),
            Arr::float($data, 'reversedAmount'),
            Arr::string($data, 'paymentUrl'),
            Arr::string($data, 'providerSessionId'),
            Arr::string($data, 'providerOrderId'),
            Arr::string($data, 'createdAt'),
            Arr::string($data, 'confirmedAt'),
            Arr::string($data, 'fulfilledAt'),
            Arr::string($data, 'voidedAt'),
            Arr::string($data, 'reversedAt'),
            Arr::string($data, 'settledAt'),
            Arr::string($data, 'checkoutExpiresAt'),
            Arr::string($data, 'expiresAt'),
            Arr::string($data, 'ejarContractNumber'),
            Arr::string($data, 'notificationLanguage'),
            Arr::string($data, 'contractNumber'),
            $customer === null ? null : Customer::fromArray($customer),
            array_map(OrderItem::fromArray(...), Arr::listOfArrays($data, 'items')),
            array_map(Installment::fromArray(...), Arr::listOfArrays($data, 'installments')),
            array_map(Fulfillment::fromArray(...), Arr::listOfArrays($data, 'fulfillments')),
            array_map(Reversal::fromArray(...), Arr::listOfArrays($data, 'reversals')),
            array_map(OrderVoid::fromArray(...), Arr::listOfArrays($data, 'voids')),
            array_map(StatusChange::fromArray(...), Arr::listOfArrays($data, 'statusHistory')),
            $data,
            $requestId,
            $replayed
        );
    }
}
