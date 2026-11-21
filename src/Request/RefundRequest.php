<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Money;

final class RefundRequest
{
    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();
        $amount = $validator->money($input, 'amount', 'Amount', true, null, false);
        $reason = $validator->optionalString($input, 'reason', 'Reason', 500);
        $validator->throwIfErrors();

        $body = ['amount' => Money::toAmount((int) $amount)];
        if ($reason !== null) {
            $body['reason'] = $reason;
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }
}
