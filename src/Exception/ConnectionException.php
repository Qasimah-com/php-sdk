<?php

declare(strict_types=1);

namespace Qasimha\Exception;

use Throwable;

final class ConnectionException extends QasimhaException
{
    public function __construct(
        string $message,
        ?Throwable $previous = null,
        public readonly ?int $curlErrorNumber = null
    ) {
        parent::__construct($message, null, null, null, [], null, $previous);
    }
}
