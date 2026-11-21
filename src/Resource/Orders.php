<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Http\RequestExecutor;
use Qasimha\Model\CancelResult;
use Qasimha\Model\CaptureResult;
use Qasimha\Model\Contract;
use Qasimha\Model\FulfillResult;
use Qasimha\Model\Order;
use Qasimha\Model\OrderCounts;
use Qasimha\Model\OrderSummary;
use Qasimha\Model\Page;
use Qasimha\Model\RefundResult;
use Qasimha\Request\FulfillRequest;
use Qasimha\Request\RefundRequest;

final class Orders
{
    public function __construct(private readonly RequestExecutor $executor)
    {
    }

    /**
     * @param array{status?: string|null, search?: string|null, page?: int|null, pageSize?: int|null} $params
     * @return Page<OrderSummary>
     */
    public function list(array $params = []): Page
    {
        $response = $this->executor->request('GET', '/merchant/orders', [
            'status' => $params['status'] ?? null,
            'search' => $params['search'] ?? null,
            'page' => $params['page'] ?? null,
            'pageSize' => $params['pageSize'] ?? null,
        ]);

        return Page::fromArray(
            $response->dataArray(),
            OrderSummary::fromArray(...),
            $response->requestId,
            $response->replayed
        );
    }

    public function get(string $id): Order
    {
        $response = $this->executor->request('GET', '/merchant/orders/' . self::id($id));

        return Order::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    public function getByReference(string $orderReferenceId): Order
    {
        $path = '/merchant/orders/by-reference/' . self::reference($orderReferenceId);
        $response = $this->executor->request('GET', $path);

        return Order::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function capture(string $id, array $options = []): CaptureResult
    {
        $path = '/merchant/orders/' . self::id($id) . '/capture';
        $response = $this->executor->request('POST', $path, [], null, $options);

        return CaptureResult::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function cancel(string $id, array $options = []): CancelResult
    {
        $path = '/merchant/orders/' . self::id($id) . '/cancel';
        $response = $this->executor->request('POST', $path, [], null, $options);

        return CancelResult::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * @param array<string, mixed>|RefundRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function refund(string $id, array|RefundRequest $request, array $options = []): RefundResult
    {
        $body = ($request instanceof RefundRequest ? $request : RefundRequest::fromArray($request))->toArray();
        $path = '/merchant/orders/' . self::id($id) . '/refund';
        $response = $this->executor->request('POST', $path, [], $body, $options);

        return RefundResult::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * @param array<string, mixed>|FulfillRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function fulfill(string $id, array|FulfillRequest $request = [], array $options = []): FulfillResult
    {
        $body = ($request instanceof FulfillRequest ? $request : FulfillRequest::fromArray($request))->toArray();
        $path = '/merchant/orders/' . self::id($id) . '/fulfill';
        $response = $this->executor->request('POST', $path, [], $body, $options);

        return FulfillResult::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    public function counts(): OrderCounts
    {
        $response = $this->executor->request('GET', '/merchant/orders/counts');

        return OrderCounts::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    public function contract(string $id): Contract
    {
        $response = $this->executor->request('GET', '/merchant/orders/' . self::id($id) . '/contract', [], null, [
            'accept' => 'application/pdf, application/json;q=0.9',
            'raw' => true,
        ]);

        return new Contract(
            $response->body,
            $response->header('Content-Type'),
            Contract::fileNameFromDisposition($response->header('Content-Disposition')),
            $response->requestId
        );
    }

    public static function id(string $id): string
    {
        if (trim($id) === '') {
            throw new ConfigurationException('An order id is required');
        }

        return rawurlencode($id);
    }

    /** Percent-encodes each segment of the reference and keeps `/` as the separator the API expects. */
    public static function reference(string $orderReferenceId): string
    {
        if (trim($orderReferenceId) === '') {
            throw new ConfigurationException('An order reference is required');
        }

        return implode('/', array_map(rawurlencode(...), explode('/', $orderReferenceId)));
    }
}
