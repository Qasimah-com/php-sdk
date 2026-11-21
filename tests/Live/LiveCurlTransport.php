<?php

declare(strict_types=1);

namespace Qasimha\Tests\Live;

use CurlHandle;
use Qasimha\Http\CurlTransport;
use Qasimha\Http\TransportRequest;

/**
 * Test-only transport: pins the API host to an address (an SSH tunnel to a dev server) and, when
 * asked, accepts that server's certificate. Neither knob exists in the SDK itself.
 */
final class LiveCurlTransport extends CurlTransport
{
    public function __construct(private readonly ?string $resolveTo, private readonly bool $insecure)
    {
    }

    protected function configureHandle(CurlHandle $handle, TransportRequest $request): void
    {
        if ($this->resolveTo !== null) {
            $host = (string) parse_url($request->url, PHP_URL_HOST);
            $port = parse_url($request->url, PHP_URL_PORT) ?? 443;
            curl_setopt($handle, CURLOPT_RESOLVE, [sprintf('%s:%d:%s', $host, $port, $this->resolveTo)]);
        }
        if ($this->insecure) {
            curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 0);
        }
    }
}
