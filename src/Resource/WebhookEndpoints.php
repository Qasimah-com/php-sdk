<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Http\RequestExecutor;
use Qasimha\Model\Page;
use Qasimha\Model\WebhookDelivery;
use Qasimha\Model\WebhookEndpoint;
use Qasimha\Model\WebhookEndpointWithSecret;
use Qasimha\Model\WebhookPing;
use Qasimha\Request\CreateWebhookEndpointRequest;
use Qasimha\Request\UpdateWebhookEndpointRequest;
use Qasimha\Util\Arr;

final class WebhookEndpoints
{
    public function __construct(private readonly RequestExecutor $executor)
    {
    }

    /**
     * @param array<string, mixed>|CreateWebhookEndpointRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function create(array|CreateWebhookEndpointRequest $request, array $options = []): WebhookEndpointWithSecret
    {
        $body = ($request instanceof CreateWebhookEndpointRequest
            ? $request
            : CreateWebhookEndpointRequest::fromArray($request))->toArray();
        $response = $this->executor->request('POST', '/merchant/webhooks', [], $body, $options);

        return WebhookEndpointWithSecret::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @return list<WebhookEndpoint> */
    public function list(): array
    {
        $response = $this->executor->request('GET', '/merchant/webhooks');
        $data = $response->data();
        $rows = is_array($data) && array_is_list($data)
            ? Arr::listOfArrays(['rows' => $data], 'rows')
            : Arr::listOfArrays($response->dataArray(), 'data');

        return array_map(WebhookEndpoint::fromArray(...), $rows);
    }

    public function get(string $id): WebhookEndpoint
    {
        $response = $this->executor->request('GET', '/merchant/webhooks/' . self::id($id));

        return WebhookEndpoint::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @param array<string, mixed>|UpdateWebhookEndpointRequest $request */
    public function update(string $id, array|UpdateWebhookEndpointRequest $request): WebhookEndpoint
    {
        $body = ($request instanceof UpdateWebhookEndpointRequest
            ? $request
            : UpdateWebhookEndpointRequest::fromArray($request))->toArray();
        $response = $this->executor->request('PUT', '/merchant/webhooks/' . self::id($id), [], $body);

        return WebhookEndpoint::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    public function delete(string $id): void
    {
        $this->executor->request('DELETE', '/merchant/webhooks/' . self::id($id));
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function rotateSecret(string $id, array $options = []): WebhookEndpointWithSecret
    {
        $path = '/merchant/webhooks/' . self::id($id) . '/rotate-secret';
        $response = $this->executor->request('POST', $path, [], null, $options);

        return WebhookEndpointWithSecret::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function ping(string $id, array $options = []): WebhookPing
    {
        $path = '/merchant/webhooks/' . self::id($id) . '/ping';
        $response = $this->executor->request('POST', $path, [], null, $options);

        return WebhookPing::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * @param array{status?: string|null, page?: int|null, pageSize?: int|null} $params
     * @return Page<WebhookDelivery>
     */
    public function listDeliveries(string $id, array $params = []): Page
    {
        $response = $this->executor->request('GET', '/merchant/webhooks/' . self::id($id) . '/deliveries', [
            'status' => $params['status'] ?? null,
            'page' => $params['page'] ?? null,
            'pageSize' => $params['pageSize'] ?? null,
        ]);

        return Page::fromArray(
            $response->dataArray(),
            WebhookDelivery::fromArray(...),
            $response->requestId,
            $response->replayed
        );
    }

    /** @param array{idempotencyKey?: string|false} $options */
    public function replayDelivery(string $id, string $deliveryId, array $options = []): WebhookDelivery
    {
        $path = '/merchant/webhooks/' . self::id($id) . '/deliveries/' . self::id($deliveryId, 'delivery') . '/replay';
        $response = $this->executor->request('POST', $path, [], null, $options);

        return WebhookDelivery::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    private static function id(string $id, string $what = 'webhook endpoint'): string
    {
        if (trim($id) === '') {
            throw new ConfigurationException(sprintf('A %s id is required', $what));
        }

        return rawurlencode($id);
    }
}
