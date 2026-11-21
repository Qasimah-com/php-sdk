<?php

declare(strict_types=1);

namespace Qasimha\Exception;

use Qasimha\Model\FieldError;
use RuntimeException;
use Throwable;

class QasimhaException extends RuntimeException
{
    /**
     * @param list<FieldError> $errors
     * @param array<string, mixed>|null $envelope
     */
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $requestId = null,
        public readonly array $errors = [],
        public readonly ?array $envelope = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** @return array<string, mixed>|null */
    public function data(): ?array
    {
        $data = $this->envelope['data'] ?? null;

        return is_array($data) ? $data : null;
    }
}
