<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Config;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\ValidationException;
use Qasimha\Http\ErrorMapper;
use Qasimha\Http\RequestExecutor;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Plans;
use Qasimha\Model\PosSession;
use Qasimha\Model\QrSession;
use Qasimha\Model\Session;
use Qasimha\Money;
use Qasimha\Request\CreatePosSessionRequest;
use Qasimha\Request\CreateQrSessionRequest;
use Qasimha\Request\CreateSessionRequest;

final class Checkout
{
    public function __construct(private readonly RequestExecutor $executor)
    {
    }

    /**
     * @param array<string, mixed>|CreateSessionRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function createSession(array|CreateSessionRequest $request, array $options = []): Session
    {
        $body = ($request instanceof CreateSessionRequest ? $request : CreateSessionRequest::fromArray($request))
            ->toArray();
        try {
            $response = $this->executor->request('POST', '/pay/session/create', [], $body, $options);
        } catch (DuplicateOrderReferenceException $exception) {
            $data = $this->replayedCreate($exception, '/pay/session/create');
            if ($data === null) {
                throw $exception;
            }

            return Session::fromArray($data, $exception->requestId);
        }

        return Session::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * @param array<string, mixed>|CreatePosSessionRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function createPosSession(array|CreatePosSessionRequest $request, array $options = []): PosSession
    {
        $body = ($request instanceof CreatePosSessionRequest ? $request : CreatePosSessionRequest::fromArray($request))
            ->toArray();
        try {
            $response = $this->executor->request('POST', '/pay/pos/create', [], $body, $options);
        } catch (DuplicateOrderReferenceException $exception) {
            $data = $this->replayedCreate($exception, '/pay/pos/create');
            if ($data === null) {
                throw $exception;
            }

            return PosSession::fromArray($data, $exception->requestId);
        }

        return PosSession::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * @param array<string, mixed>|CreateQrSessionRequest $request
     * @param array{idempotencyKey?: string|false} $options
     */
    public function createQrSession(array|CreateQrSessionRequest $request, array $options = []): QrSession
    {
        $body = ($request instanceof CreateQrSessionRequest ? $request : CreateQrSessionRequest::fromArray($request))
            ->toArray();
        try {
            $response = $this->executor->request('POST', '/pay/qr/create', [], $body, $options);
        } catch (DuplicateOrderReferenceException $exception) {
            $data = $this->replayedCreate($exception, '/pay/qr/create');
            if ($data === null) {
                throw $exception;
            }

            return QrSession::fromArray($data, $exception->requestId);
        }

        $session = QrSession::fromArray($response->dataArray(), $response->requestId, $response->replayed);
        // A declined QR order answers 201 with an empty URL today; callers see the same outcome as
        // the session endpoint's 422.
        $declined = $session->status !== null && strcasecmp($session->status, OrderStatus::DECLINED) === 0;
        if ($declined || $session->qrCodeUrl === null || $session->qrCodeUrl === '') {
            throw new OrderDeclinedException(
                'The order was declined and no QR session was created',
                $session->orderId,
                ErrorMapper::ORDER_DECLINED,
                $response->statusCode,
                $response->requestId,
                [],
                $response->envelope
            );
        }

        return $session;
    }

    /**
     * The instalment plans the merchant's policy offers for an amount, quoted with the publishable
     * key alone: the secret key is not sent. `plans` is empty outside [minAmount, maxAmount].
     *
     * @param array{lang?: string, publishableKey?: string} $options
     */
    public function getPlans(float|int|string $amount, array $options = []): Plans
    {
        $config = $this->executor->config();
        $publishableKey = $config->publishableKey($options['publishableKey'] ?? null);

        $halalas = Money::halalas($amount, 'Amount');
        if ($halalas <= 0) {
            throw ValidationException::forField('Amount', 'must be greater than zero');
        }

        $lang = strtolower($options['lang'] ?? $config->language);
        if (!in_array($lang, Config::LANGUAGES, true)) {
            throw new ConfigurationException('lang must be "en" or "ar"');
        }

        $response = $this->executor->request('GET', '/widget/plans', [
            'amount' => Money::format($halalas),
            'currency' => 'SAR',
            'lang' => $lang,
        ], null, ['publicKey' => $publishableKey]);

        return Plans::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }

    /**
     * A duplicate answered on a retry is the earlier attempt that timed out after the API had
     * already created the order; the envelope's data is that order.
     *
     * @return array<string, mixed>|null
     */
    private function replayedCreate(DuplicateOrderReferenceException $exception, string $path): ?array
    {
        if ($exception->attempt <= 1 || $exception->existingOrderId === null) {
            return null;
        }
        $this->executor->log('info', 'duplicate order reference on retry treated as the earlier success', [
            'method' => 'POST',
            'path' => $path,
            'status' => $exception->httpStatus,
            'requestId' => $exception->requestId,
            'attempt' => $exception->attempt,
            'code' => $exception->errorCode,
        ]);

        return $exception->data() ?? [];
    }
}
