<?php

declare(strict_types=1);

namespace Qasimha;

use Closure;
use LogicException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Http\CurlTransport;
use Qasimha\Http\Psr18Transport;
use Qasimha\Http\TransportInterface;

final class Config
{
    public const DEFAULT_TIMEOUT_MS = 30000;
    public const DEFAULT_MAX_RETRIES = 2;
    public const MAX_RETRIES_LIMIT = 5;
    public const LANGUAGES = ['en', 'ar'];

    private const KEY_PATTERN = '/^sk_(test|live)_[A-Za-z0-9]+$/';
    private const PUBLISHABLE_KEY_PATTERN = '/^pk_(test|live)_[A-Za-z0-9]+$/';
    private const OPTIONS = [
        'environment', 'baseUrl', 'timeout', 'maxRetries', 'webhookSecret', 'publishableKey', 'language',
        'userAgentSuffix', 'logger', 'httpClient', 'requestFactory', 'streamFactory', 'transport', 'sleeper',
    ];

    /**
     * @param Closure(string, string, array<string, mixed>): void|null $logger
     * @param Closure(int): void $sleeper
     */
    private function __construct(
        private readonly string $apiKey,
        public readonly Environment $environment,
        public readonly string $baseUrl,
        public readonly int $timeoutMs,
        public readonly int $maxRetries,
        private readonly ?string $webhookSecret,
        private readonly ?string $publishableKey,
        public readonly string $language,
        public readonly ?string $userAgentSuffix,
        private readonly ?Closure $logger,
        public readonly TransportInterface $transport,
        private readonly Closure $sleeper,
    ) {
    }

    /**
     * @param array{
     *     environment?: Environment|string,
     *     baseUrl?: string,
     *     timeout?: int,
     *     maxRetries?: int,
     *     webhookSecret?: string,
     *     publishableKey?: string,
     *     language?: string,
     *     userAgentSuffix?: string,
     *     logger?: callable(string, string, array<string, mixed>): void,
     *     httpClient?: ClientInterface,
     *     requestFactory?: RequestFactoryInterface,
     *     streamFactory?: StreamFactoryInterface,
     *     transport?: TransportInterface,
     *     sleeper?: callable(int): void,
     * } $options
     */
    public static function fromApiKey(string $apiKey, array $options = []): self
    {
        $unknown = array_keys(array_diff_key($options, array_flip(self::OPTIONS)));
        if ($unknown !== []) {
            throw new ConfigurationException(sprintf('Unknown option "%s"', implode('", "', $unknown)));
        }

        if (preg_match(self::KEY_PATTERN, $apiKey) !== 1) {
            throw new ConfigurationException(
                'apiKey is required and must look like sk_test_… or sk_live_… (letters and digits only)'
            );
        }

        $inferred = Environment::fromApiKey($apiKey);
        $environment = self::environmentOption($options['environment'] ?? null) ?? $inferred;
        $baseUrl = $options['baseUrl'] ?? null;

        if ($baseUrl === null) {
            if ($environment !== $inferred) {
                throw new ConfigurationException(sprintf(
                    'environment "%s" contradicts the API key prefix, which belongs to "%s"',
                    $environment->value,
                    $inferred->value
                ));
            }
            $baseUrl = $environment->baseUrl();
        } else {
            $baseUrl = self::validateBaseUrl($baseUrl);
        }

        $timeout = $options['timeout'] ?? self::DEFAULT_TIMEOUT_MS;
        if ($timeout <= 0) {
            throw new ConfigurationException('timeout must be a positive number of milliseconds');
        }

        $maxRetries = $options['maxRetries'] ?? self::DEFAULT_MAX_RETRIES;
        if ($maxRetries < 0 || $maxRetries > self::MAX_RETRIES_LIMIT) {
            throw new ConfigurationException(sprintf('maxRetries must be between 0 and %d', self::MAX_RETRIES_LIMIT));
        }

        $language = strtolower($options['language'] ?? 'en');
        if (!in_array($language, self::LANGUAGES, true)) {
            throw new ConfigurationException('language must be "en" or "ar"');
        }

        $webhookSecret = $options['webhookSecret'] ?? null;
        if ($webhookSecret !== null && $webhookSecret === '') {
            throw new ConfigurationException('webhookSecret must not be empty when given');
        }

        $publishableKey = isset($options['publishableKey'])
            ? self::validatePublishableKey($options['publishableKey'], $inferred)
            : null;

        $suffix = isset($options['userAgentSuffix']) ? self::sanitizeHeaderToken($options['userAgentSuffix']) : null;
        if ($suffix === '') {
            $suffix = null;
        }

        $logger = isset($options['logger']) ? Closure::fromCallable($options['logger']) : null;
        $sleeper = isset($options['sleeper'])
            ? Closure::fromCallable($options['sleeper'])
            : static function (int $milliseconds): void {
                usleep($milliseconds * 1000);
            };

        return new self(
            $apiKey,
            $environment,
            $baseUrl,
            $timeout,
            $maxRetries,
            $webhookSecret,
            $publishableKey,
            $language,
            $suffix,
            $logger,
            self::resolveTransport($options),
            $sleeper,
        );
    }

    /** @internal read by the request pipeline only; never log or display it */
    public function apiKey(): string
    {
        return $this->apiKey;
    }

    public function maskedKey(): string
    {
        return self::maskKey($this->apiKey);
    }

    public function maskedPublishableKey(): ?string
    {
        return $this->publishableKey === null ? null : self::maskKey($this->publishableKey);
    }

    /**
     * The key for a publishable-key call: the per-call override when given, else the configured one.
     *
     * @internal read by the request pipeline only; never log or display it
     */
    public function publishableKey(?string $override = null): string
    {
        if ($override !== null) {
            return self::validatePublishableKey($override, Environment::fromApiKey($this->apiKey));
        }
        if ($this->publishableKey === null) {
            throw new ConfigurationException(
                'publishableKey is required for this call: pass it as a client option or per call'
            );
        }

        return $this->publishableKey;
    }

    public static function maskKey(string $apiKey): string
    {
        $prefixLength = strlen('sk_test_');
        $tail = substr($apiKey, $prefixLength);

        return substr($apiKey, 0, $prefixLength) . '…' . substr($tail, -min(4, strlen($tail)));
    }

    public function webhookSecret(): ?string
    {
        return $this->webhookSecret;
    }

    public function userAgent(): string
    {
        $agent = sprintf('qasimha-sdk-php/%s (php/%s; %s)', Version::SDK, PHP_VERSION, PHP_OS_FAMILY);

        return $this->userAgentSuffix === null ? $agent : $agent . ' ' . $this->userAgentSuffix;
    }

    /** @param array<string, mixed> $fields */
    public function log(string $level, string $message, array $fields): void
    {
        if ($this->logger !== null) {
            ($this->logger)($level, $message, $fields);
        }
    }

    public function sleep(int $milliseconds): void
    {
        ($this->sleeper)($milliseconds);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => $this->maskedKey(),
            'environment' => $this->environment->value,
            'baseUrl' => $this->baseUrl,
            'timeoutMs' => $this->timeoutMs,
            'maxRetries' => $this->maxRetries,
            'webhookSecret' => $this->webhookSecret === null ? null : '***',
            'publishableKey' => $this->maskedPublishableKey(),
            'language' => $this->language,
            'userAgentSuffix' => $this->userAgentSuffix,
            'transport' => $this->transport::class,
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Qasimha\Config holds the API key and cannot be serialised');
    }

    private static function environmentOption(Environment|string|null $value): ?Environment
    {
        if ($value === null || $value instanceof Environment) {
            return $value;
        }
        $environment = Environment::tryFrom(strtolower($value));
        if ($environment === null) {
            throw new ConfigurationException('environment must be "sandbox" or "production"');
        }

        return $environment;
    }

    private static function validatePublishableKey(string $publishableKey, Environment $secretKeyEnvironment): string
    {
        if (preg_match(self::PUBLISHABLE_KEY_PATTERN, $publishableKey) !== 1) {
            throw new ConfigurationException(
                'publishableKey must look like pk_test_… or pk_live_… (letters and digits only)'
            );
        }
        $environment = Environment::fromApiKey($publishableKey);
        if ($environment !== $secretKeyEnvironment) {
            throw new ConfigurationException(sprintf(
                'publishableKey belongs to "%s" but the API key belongs to "%s"; both must be test or both live',
                $environment->value,
                $secretKeyEnvironment->value
            ));
        }

        return $publishableKey;
    }

    private static function validateBaseUrl(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            throw new ConfigurationException('baseUrl must be an absolute URL');
        }
        $loopback = in_array($host, ['localhost', '127.0.0.1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $loopback)) {
            throw new ConfigurationException('baseUrl must use https:// (http:// is allowed for localhost only)');
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            throw new ConfigurationException('baseUrl must not carry a query string or fragment');
        }

        return rtrim($baseUrl, '/');
    }

    private static function sanitizeHeaderToken(string $value): string
    {
        return trim((string) preg_replace('/[^\x20-\x7E]/', '', $value));
    }

    /**
     * @param array{
     *     httpClient?: ClientInterface,
     *     requestFactory?: RequestFactoryInterface,
     *     streamFactory?: StreamFactoryInterface,
     *     transport?: TransportInterface,
     * } $options
     */
    private static function resolveTransport(array $options): TransportInterface
    {
        if (isset($options['transport'])) {
            return $options['transport'];
        }
        $client = $options['httpClient'] ?? null;
        if ($client === null) {
            return new CurlTransport();
        }
        $requestFactory = $options['requestFactory'] ?? ($client instanceof RequestFactoryInterface ? $client : null);
        $streamFactory = $options['streamFactory'] ?? ($client instanceof StreamFactoryInterface ? $client : null);
        if ($requestFactory === null || $streamFactory === null) {
            throw new ConfigurationException(
                'httpClient needs PSR-17 factories: pass requestFactory and streamFactory, '
                . 'or a client that implements them (Symfony Psr18Client does)'
            );
        }

        return new Psr18Transport($client, $requestFactory, $streamFactory);
    }
}
