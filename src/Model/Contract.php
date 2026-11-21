<?php

declare(strict_types=1);

namespace Qasimha\Model;

final class Contract
{
    public function __construct(
        public readonly string $bytes,
        public readonly ?string $contentType,
        public readonly ?string $fileName,
        public readonly ?string $requestId = null,
    ) {
    }

    public static function fileNameFromDisposition(?string $contentDisposition): ?string
    {
        if ($contentDisposition === null) {
            return null;
        }
        if (preg_match("/filename\\*=(?:UTF-8|utf-8)''([^;]+)/", $contentDisposition, $match) === 1) {
            return rawurldecode(trim($match[1]));
        }
        if (preg_match('/filename="?([^";]+)"?/', $contentDisposition, $match) === 1) {
            return trim($match[1]);
        }

        return null;
    }
}
