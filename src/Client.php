<?php

declare(strict_types=1);

namespace Qasimha;

use Qasimha\Http\RequestExecutor;
use Qasimha\Resource\Checkout;
use Qasimha\Resource\CheckoutLinks;
use Qasimha\Resource\Orders;
use Qasimha\Resource\Settlements;
use Qasimha\Resource\WebhookEndpoints;
use Qasimha\Resource\Webhooks;

final class Client
{
    private readonly Checkout $checkout;
    private readonly Orders $orders;
    private readonly CheckoutLinks $checkoutLinks;
    private readonly Settlements $settlements;
    private readonly Webhooks $webhooks;
    private readonly WebhookEndpoints $webhookEndpoints;

    public function __construct(private readonly Config $config)
    {
        $executor = new RequestExecutor($config);
        $this->checkout = new Checkout($executor);
        $this->orders = new Orders($executor);
        $this->checkoutLinks = new CheckoutLinks($executor);
        $this->settlements = new Settlements($executor);
        $this->webhooks = new Webhooks($config->webhookSecret());
        $this->webhookEndpoints = new WebhookEndpoints($executor);
    }

    /** @param array<string, mixed> $options see Config::fromApiKey() */
    public static function create(string $apiKey, array $options = []): self
    {
        return new self(Config::fromApiKey($apiKey, $options));
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function maskedKey(): string
    {
        return $this->config->maskedKey();
    }

    public function checkout(): Checkout
    {
        return $this->checkout;
    }

    public function orders(): Orders
    {
        return $this->orders;
    }

    public function checkoutLinks(): CheckoutLinks
    {
        return $this->checkoutLinks;
    }

    public function settlements(): Settlements
    {
        return $this->settlements;
    }

    public function webhooks(): Webhooks
    {
        return $this->webhooks;
    }

    public function webhookEndpoints(): WebhookEndpoints
    {
        return $this->webhookEndpoints;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['config' => $this->config->__debugInfo()];
    }
}
