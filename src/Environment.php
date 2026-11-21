<?php

declare(strict_types=1);

namespace Qasimha;

enum Environment: string
{
    case Sandbox = 'sandbox';
    case Production = 'production';

    public function baseUrl(): string
    {
        return match ($this) {
            self::Production => 'https://api.qasimha.com',
            self::Sandbox => 'https://api-uat.qasimha.com',
        };
    }

    /** Secret (sk_) and publishable (pk_) keys carry the same live/test marker. */
    public static function fromApiKey(string $apiKey): self
    {
        return preg_match('/^[sp]k_live_/', $apiKey) === 1 ? self::Production : self::Sandbox;
    }
}
