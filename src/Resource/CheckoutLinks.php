<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Http\RequestExecutor;
use Qasimha\Model\CheckoutLink;
use Qasimha\Request\CreateCheckoutLinkRequest;
use Qasimha\Util\Arr;

final class CheckoutLinks
{
    public function __construct(private readonly RequestExecutor $executor)
    {
    }

    /**
     * @param array<string, mixed>|CreateCheckoutLinkRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function create(array|CreateCheckoutLinkRequest $request, array $options = []): CheckoutLink
    {
        $body = ($request instanceof CreateCheckoutLinkRequest
            ? $request
            : CreateCheckoutLinkRequest::fromArray($request))->toArray();
        try {
            $response = $this->executor->request('POST', '/merchant/checkout-links', [], $body, $options);
        } catch (DuplicateOrderReferenceException $exception) {
            if ($exception->attempt <= 1 || $exception->existingOrderId === null) {
                throw $exception;
            }
            $this->executor->log('info', 'duplicate order reference on retry treated as the earlier success', [
                'method' => 'POST',
                'path' => '/merchant/checkout-links',
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
                'attempt' => $exception->attempt,
                'code' => $exception->errorCode,
            ]);

            return CheckoutLink::fromArray($exception->data() ?? [], $exception->requestId);
        }

        return CheckoutLink::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @return list<CheckoutLink> */
    public function list(): array
    {
        $response = $this->executor->request('GET', '/merchant/checkout-links');
        $data = $response->dataArray();
        $rows = isset($data['items']) ? Arr::listOfArrays($data, 'items') : Arr::listOfArrays($data, 'data');

        return array_map(CheckoutLink::fromArray(...), $rows);
    }

    public function get(string $id): CheckoutLink
    {
        $response = $this->executor->request('GET', '/merchant/checkout-links/' . self::id($id));

        return CheckoutLink::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function cancel(string $id, array $options = []): CheckoutLink
    {
        $response = $this->executor->request(
            'POST',
            '/merchant/checkout-links/' . self::id($id) . '/cancel',
            [],
            null,
            $options
        );
        $data = $response->data();
        $data = is_array($data) ? Arr::assoc($data) : [];
        $data['id'] ??= $id;

        return CheckoutLink::fromArray($data, $response->requestId, $response->replayed);
    }

    private static function id(string $id): string
    {
        if (trim($id) === '') {
            throw new ConfigurationException('A checkout link id is required');
        }

        return rawurlencode($id);
    }
}
