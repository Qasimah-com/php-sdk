<?php

declare(strict_types=1);

namespace Qasimha\Http;

use Qasimha\Exception\ConnectionException;

interface TransportInterface
{
    /** @throws ConnectionException on DNS, TLS, socket or timeout failure */
    public function send(TransportRequest $request): TransportResponse;
}
