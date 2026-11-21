<?php

declare(strict_types=1);

namespace Qasimha\Http;

use CurlHandle;
use Qasimha\Exception\ConnectionException;

class CurlTransport implements TransportInterface
{
    public function send(TransportRequest $request): TransportResponse
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new ConnectionException('curl could not be initialised');
        }

        /** @var list<string> $headerLines */
        $headerLines = [];
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $request->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $request->timeoutMs,
            CURLOPT_ACCEPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $this->headerLines($request),
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$headerLines): int {
                // A new status line starts a new header block (100-continue, then the real response).
                if (str_starts_with($line, 'HTTP/')) {
                    $headerLines = [];
                } else {
                    $headerLines[] = $line;
                }

                return strlen($line);
            },
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        curl_setopt_array($handle, $options);
        $this->configureHandle($handle, $request);

        $body = curl_exec($handle);
        $errorNumber = curl_errno($handle);
        if ($errorNumber !== 0 || !is_string($body)) {
            $message = curl_error($handle);
            throw new ConnectionException(
                sprintf('%s (curl error %d)', $message !== '' ? $message : 'transport failure', $errorNumber),
                null,
                $errorNumber
            );
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return new TransportResponse($status, self::parseHeaders($headerLines), $body);
    }

    /**
     * Extension point for test harnesses (host resolution, local certificate authorities). It is not
     * a configuration surface: production code must leave certificate validation at the runtime default.
     */
    protected function configureHandle(CurlHandle $handle, TransportRequest $request): void
    {
    }

    /** @return list<string> */
    private function headerLines(TransportRequest $request): array
    {
        $lines = [];
        foreach ($request->headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        if ($request->body === null && $request->method !== 'GET') {
            $lines[] = 'Content-Length: 0';
        }
        // Without this curl waits up to a second for a 100-continue on larger bodies.
        $lines[] = 'Expect:';

        return $lines;
    }

    /**
     * @param list<string> $lines
     * @return array<string, list<string>>
     */
    private static function parseHeaders(array $lines): array
    {
        $headers = [];
        foreach ($lines as $line) {
            $separator = strpos($line, ':');
            if ($separator === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $separator)));
            $headers[$name][] = trim(substr($line, $separator + 1));
        }

        return $headers;
    }
}
