<?php

declare(strict_types=1);

namespace Qasimha\Exception;

final class WebhookSignatureException extends QasimhaException
{
    public const MISSING_HEADER = 'missing_header';
    public const MALFORMED_HEADER = 'malformed_header';
    public const TIMESTAMP_OUTSIDE_TOLERANCE = 'timestamp_outside_tolerance';
    public const SIGNATURE_MISMATCH = 'signature_mismatch';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
