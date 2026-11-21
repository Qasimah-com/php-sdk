<?php

// Router for the built-in web server used by CurlTransportTest.

declare(strict_types=1);

$path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = (string) file_get_contents('php://input');
$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
    }
}
foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        $headers[$name] = $_SERVER[$key];
    }
}

$envelope = static fn (bool $success, string $code, mixed $data, string $uuid): string => json_encode([
    'success' => $success,
    'uuid' => $uuid,
    'code' => $code,
    'message' => $code,
    'data' => $data,
    'errors' => null,
], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

header('Content-Type: application/json; charset=utf-8');
header('X-Request-Id: srv-' . bin2hex(random_bytes(4)));

if ($path === '/echo') {
    echo json_encode([
        'method' => $method,
        'path' => $path,
        'query' => $_GET,
        'headers' => $headers,
        'body' => $body,
    ], JSON_THROW_ON_ERROR);
} elseif (preg_match('#^/status/(\d+)$#', $path, $match) === 1) {
    $status = (int) $match[1];
    http_response_code($status);
    if ($status === 429) {
        header('Retry-After: 1');
    }
    echo $envelope(false, 'STATUS_' . $status, null, 'u-' . $status);
} elseif ($path === '/redirect') {
    http_response_code(302);
    header('Location: /echo');
} elseif ($path === '/slow') {
    usleep(1500000);
    echo $envelope(true, 'SLOW', null, 'u-slow');
} elseif ($path === '/empty401' || $path === '/api/v1/merchant/orders/unauthorised') {
    http_response_code(401);
    header_remove('Content-Type');
    header('WWW-Authenticate: ApiKey realm="merchant-api"');
} elseif ($path === '/api/v1/merchant/orders/counts') {
    echo $envelope(true, 'SUCCESS', [
        'all' => 3, 'approved' => 1, 'authorised' => 0, 'captured' => 2, 'refunded' => 0, 'cancelled' => 0,
    ], 'u-counts');
} elseif ($path === '/api/v1/pay/session/create' && $method === 'POST') {
    http_response_code(201);
    echo $envelope(true, 'SESSION_CREATED', [
        'installmentId' => 'ord-curl-1',
        'providerSessionId' => 'sess-curl',
        'paymentUrl' => 'https://checkout.example/pay/ord-curl-1',
        'status' => 'New',
        'echo' => ['headers' => $headers, 'body' => json_decode($body, true)],
    ], 'u-session');
} elseif ($path === '/api/v1/merchant/orders/missing/contract') {
    http_response_code(404);
    echo $envelope(false, 'NOT_FOUND', null, 'u-404');
} elseif (preg_match('#^/api/v1/merchant/orders/([^/]+)/contract$#', $path) === 1) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="contract.pdf"');
    echo "%PDF-1.4 fake";
} else {
    http_response_code(404);
    echo $envelope(false, 'NOT_FOUND', null, 'u-404');
}
