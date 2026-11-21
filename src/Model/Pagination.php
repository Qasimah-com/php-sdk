<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Pagination
{
    public function __construct(
        public readonly int $totalItems,
        public readonly int $page,
        public readonly int $pageSize,
        public readonly int $totalPages,
    ) {
    }

    /** @param array<string, mixed>|null $data */
    public static function fromArray(?array $data, int $itemCount): self
    {
        $data ??= [];

        return new self(
            Arr::int($data, 'totalItems') ?? $itemCount,
            Arr::int($data, 'page') ?? 1,
            Arr::int($data, 'pageSize') ?? $itemCount,
            Arr::int($data, 'totalPages') ?? 1
        );
    }
}
