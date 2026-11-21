<?php

declare(strict_types=1);

namespace Qasimha\Exception;

use Qasimha\Model\FieldError;

final class ValidationException extends QasimhaException
{
    public static function forField(string $field, string $message): self
    {
        return self::fromFieldErrors([new FieldError($field, $message)]);
    }

    /** @param list<FieldError> $errors */
    public static function fromFieldErrors(array $errors): self
    {
        $summary = implode('; ', array_map(
            static fn (FieldError $error): string => $error->field . ': ' . $error->message,
            $errors
        ));

        return new self('Request refused before sending: ' . $summary, 'VALIDATION_ERROR', null, null, $errors);
    }

    public function fieldMessage(string $field): ?string
    {
        foreach ($this->errors as $error) {
            if ($error->field === $field) {
                return $error->message;
            }
        }

        return null;
    }
}
