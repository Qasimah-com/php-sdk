<?php

declare(strict_types=1);

namespace Qasimha\Tests\Support;

use Closure;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Throwable;

/**
 * A PSR-18 client with scripted responses. It also implements the PSR-17 factories so the SDK
 * can be configured with it alone, the way Symfony's Psr18Client is.
 */
final class FakeHttpClient implements ClientInterface, RequestFactoryInterface, StreamFactoryInterface
{
    private readonly Psr17Factory $factory;

    /** @var list<ResponseInterface|Throwable|Closure(RequestInterface): (ResponseInterface|Throwable)> */
    private array $queue = [];

    /** @var list<RecordedRequest> */
    public array $requests = [];

    public function __construct()
    {
        $this->factory = new Psr17Factory();
    }

    /** @param ResponseInterface|Throwable|Closure(RequestInterface): (ResponseInterface|Throwable) $response */
    public function queue(ResponseInterface|Throwable|Closure $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * @param array<string, mixed> $envelope
     * @param array<string, string> $headers
     */
    public function json(int $status, array $envelope, array $headers = []): self
    {
        $body = json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        return $this->raw($status, $body, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    /** @param array<string, string> $headers */
    public function raw(int $status, string $body, array $headers = []): self
    {
        $response = $this->factory->createResponse($status)->withBody($this->factory->createStream($body));
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $this->queue($response);
    }

    public function networkFailure(string $message = 'connection refused'): self
    {
        return $this->queue(static fn (RequestInterface $request): Throwable => FakeNetworkException::for($request, $message));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = array_values($values);
        }
        $this->requests[] = new RecordedRequest(
            $request->getMethod(),
            (string) $request->getUri(),
            $headers,
            (string) $request->getBody()
        );
        if ($this->queue === []) {
            throw new LogicException('No scripted response left for ' . $request->getMethod() . ' ' . $request->getUri());
        }
        $next = array_shift($this->queue);
        if ($next instanceof Closure) {
            $next = $next($request);
        }
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    public function lastRequest(): RecordedRequest
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new LogicException('No request was sent');
        }

        return $last;
    }

    public function pending(): int
    {
        return count($this->queue);
    }

    public function createRequest(string $method, $uri): RequestInterface
    {
        return $this->factory->createRequest($method, $uri);
    }

    public function createStream(string $content = ''): StreamInterface
    {
        return $this->factory->createStream($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        return $this->factory->createStreamFromFile($filename, $mode);
    }

    /** @param resource $resource */
    public function createStreamFromResource($resource): StreamInterface
    {
        return $this->factory->createStreamFromResource($resource);
    }
}
