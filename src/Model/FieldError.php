<?php

declare(strict_types=1);

namespace Qasimha\Model;

final class FieldError
{
    public function __construct(public readonly string $field, public readonly string $message)
    {
    }
}
