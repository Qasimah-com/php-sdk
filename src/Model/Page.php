<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

/** @template T of object */
final class Page
{
    /**
     * @param list<T> $items
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly array $items,
        public readonly Pagination $pagination,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /**
     * @template U of object
     * @param array<string, mixed> $data
     * @param callable(array<string, mixed>): U $mapper
     * @return self<U>
     */
    public static function fromArray(
        array $data,
        callable $mapper,
        ?string $requestId = null,
        bool $replayed = false
    ): self {
        $rows = isset($data['items']) && is_array($data['items'])
            ? Arr::listOfArrays($data, 'items')
            : Arr::listOfArrays($data, 'data');
        $items = [];
        foreach ($rows as $row) {
            $items[] = $mapper($row);
        }

        $pagination = Pagination::fromArray(Arr::array($data, 'pagination'), count($items));

        return new self($items, $pagination, $data, $requestId, $replayed);
    }
}
