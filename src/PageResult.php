<?php

/**
 * This file is part of milpa/filtered-queries — zero-ORM filtered queries and natural-key uniqueness for Milpa apps.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/filtered-queries
 */

declare(strict_types=1);

namespace Milpa\FilteredQueries;

use Milpa\Data\EntityInterface;

/**
 * Immutable paginated slice returned by {@see EntityQuery::paginate()}, carrying the matching page items
 * alongside the full filtered count and pagination cursor metadata.
 *
 * @template T of EntityInterface
 */
final readonly class PageResult
{
    /**
     * Whether additional matching items exist past this page.
     */
    public bool $hasMore;

    /**
     * @param list<T> $items  entities in this page slice
     * @param int     $total  total matching entities before slicing
     * @param int     $limit  requested page size
     * @param int     $offset requested start offset
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $limit,
        public int $offset,
    ) {
        $this->hasMore = ($offset + \count($items)) < $total;
    }

    /**
     * Number of items included in this page slice.
     */
    public function count(): int
    {
        return \count($this->items);
    }

    /**
     * Whether this page slice contains zero items.
     */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Serializes the page into an operation-ready associative array.
     *
     * @param (callable(T): array<string, mixed>)|null $mapper optional entity-to-array mapper (defaults to EntityInterface::toArray())
     *
     * @return array{items: list<array<string, mixed>>, total: int, limit: int, offset: int, has_more: bool}
     */
    public function toArray(?callable $mapper = null): array
    {
        $rows = [];
        foreach ($this->items as $item) {
            $rows[] = $mapper !== null ? $mapper($item) : $item->toArray();
        }

        return [
            'items' => $rows,
            'total' => $this->total,
            'limit' => $this->limit,
            'offset' => $this->offset,
            'has_more' => $this->hasMore,
        ];
    }
}
