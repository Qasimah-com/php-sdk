<?php

declare(strict_types=1);

namespace Qasimha\Tests\Support;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

final class FakeNetworkException extends RuntimeException implements NetworkExceptionInterface
{
    private RequestInterface $request;

    public static function for(RequestInterface $request, string $message = 'connection refused'): self
    {
        $exception = new self($message);
        $exception->request = $request;

        return $exception;
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
