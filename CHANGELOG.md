# Changelog

All notable changes to `qasimha/php-sdk` are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `checkout()->getPlans($amount, ['lang' => …, 'publishableKey' => …])` — `GET /widget/plans`, the
  instalment plans the merchant's policy offers for an amount, as `Plans { merchantName, currency,
  minAmount, maxAmount, plans: Plan[] }`. The request carries the publishable key in `X-Public-Key`
  and never the secret key; an amount outside the policy's range comes back with an empty `plans`,
  not an exception. The amount is checked locally like a basket amount.
- `publishableKey` client option (`pk_test_…` / `pk_live_…`), validated at construction and refused
  when its environment differs from the API key's; `getPlans` also takes the key per call and throws
  `ConfigurationException` before sending when neither is set. `Config::maskedPublishableKey()` and
  `__debugInfo` show it masked; the logger never sees it.
- `orders()->getByReference($orderReferenceId)` — `GET /merchant/orders/by-reference/{ref}`, the same
  `Order` as `get()`; the reference is percent-encoded per segment with `/` kept as the separator.
- `webhookEndpoints()` resource over `/merchant/webhooks` (scope `webhooks:manage`): `create`, `list`,
  `get`, `update`, `delete`, `rotateSecret`, `ping`, `listDeliveries` and `replayDelivery`, with the
  `WebhookEndpoint`, `WebhookEndpointWithSecret`, `WebhookDelivery` and `WebhookPing` models.
- Client-side validation of a webhook endpoint before sending: `url` must be `https://` with a host,
  without credentials or a fragment and at most 1024 characters; `description` at most 200 characters;
  every `events` entry a known event type (`order.completed` is normalised to `order.confirmed`).
- `Qasimha\Webhook\EventType` — the event catalogue as constants.
- `WebhookEndpointWithSecret` masks the secret in `var_dump`, `print_r` and `json_encode`, keeps it
  out of `raw` and refuses `serialize()`.

- Optional `language` (`ar` | `en`) on `createSession` and `createQrSession`, sent in the body only
  when given and checked locally like the checkout-link `language`.

### Changed

- A basket line's `type` is optional on `createSession`, `createPosSession` and `createQrSession`;
  when given it is free text of at most 50 characters.
- A checkout link needs `amount` only when it has no `items`; with items and no amount the field is
  left out and the API computes the total.
- A `merchantUrl` with only `cancel` is refused locally: `success` and `failure` are both required
  whenever the object is given.
- `PUT` and `DELETE` requests are retried like `GET`s on connection failures, 429, 502, 503 and 504.
- `raw` on `Order`, `OrderSummary` and `StatusChange` follows the typed order responses of the
  API: enum names instead of integers, and internal fields that are not part of the contract
  (including `metadata`) are no longer included.

### Deprecated

- `paymentType` on `createSession`: the API ignores it. It is no longer sent by default; a value the
  caller sets is still validated and sent.

## [0.1.0] - 2026-09-25

### Added

- `Qasimha\Client` with `checkout()`, `orders()`, `checkoutLinks()`, `settlements()` and `webhooks()`
  resources over the merchant API v1 (`/api/v1`).
- `Qasimha\Config::fromApiKey()` with environment inference from the key prefix, a `baseUrl`
  override for test servers, per-attempt `timeout`, `maxRetries`, `language`, `userAgentSuffix`,
  `webhookSecret` and an optional logger callback.
- Built-in curl transport for hosts without a PSR-18 client, plus `Psr18Transport` for Guzzle 7,
  Symfony HttpClient or any PSR-18 client with PSR-17 factories.
- Client-side basket validation to the halala before a session is created, naming the failing
  field the way the API does.
- `merchantUrl` return URLs on session, POS, QR and checkout-link creation, validated locally per
  the return-URL contract (`MerchantUrl.Success` …); `notification` is refused as reserved.
- Typed, immutable result models with the untyped envelope reachable through `raw`; enum values
  exposed by name whether the API sends the integer or the name.
- The full error model as exceptions under `Qasimha\Exception\`, including
  `DuplicateOrderReferenceException` (with the existing order) and `OrderDeclinedException`.
- Retries with exponential backoff and jitter on connection failures, 429, 502, 503 and 504;
  `Retry-After` honoured; a UUID v4 `Idempotency-Key` on every POST; the duplicate-on-retry
  answer returned as the earlier success.
- Webhook verification for both the `sha256=` and the `t=…,v1=…` signature formats with
  constant-time comparison and a replay-tolerance window.
- A live smoke test against a real environment, enabled by `QASIMHA_API_KEY` and `QASIMHA_BASE_URL`.
