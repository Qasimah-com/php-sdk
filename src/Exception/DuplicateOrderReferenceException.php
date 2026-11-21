<?php

declare(strict_types=1);

namespace Qasimha\Exception;

use Qasimha\Model\FieldError;

final class DuplicateOrderReferenceException extends ConflictException
{
    /**
     * @param list<FieldError> $errors
     * @param array<string, mixed>|null $envelope
     */
    public function __construct(
        string $message,
        public readonly ?string $existingOrderId,
        public readonly ?string $existingPaymentUrl,
        public readonly int $attempt,
        ?string $errorCode = null,
        ?int $httpStatus = null,
        ?string $requestId = null,
        array $errors = [],
        ?array $envelope = null,
    ) {
        parent::__construct($message, $errorCode, $httpStatus, $requestId, $errors, $envelope);
    }
}
