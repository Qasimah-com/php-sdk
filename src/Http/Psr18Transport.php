<?php

declare(strict_types=1);

namespace Qasimha\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Qasimha\Exception\ConnectionException;

final class Psr18Transport implements TransportInterface
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $psrRequest = $this->requestFactory->createRequest($request->method, $request->url);
        foreach ($request->headers as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }
        if ($request->body !== null) {
            $psrRequest = $psrRequest->withBody($this->streamFactory->createStream($request->body));
        }

        try {
            $psrResponse = $this->client->sendRequest($psrRequest);
        } catch (ClientExceptionInterface $exception) {
            throw new ConnectionException($exception->getMessage(), $exception);
        }

        return new TransportResponse(
            $psrResponse->getStatusCode(),
            TransportResponse::normalizeHeaders($psrResponse->getHeaders()),
            (string) $psrResponse->getBody()
        );
    }
}
