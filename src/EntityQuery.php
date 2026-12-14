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

use BackedEnum;
use Closure;
use Milpa\Data\EntityInterface;
use Milpa\Data\RepositoryInterface;

/**
 * Immutable fluent query runner bound to any {@see RepositoryInterface}.
 *
 * Every filter, sort, and slice method returns a new {@see self} carrying an updated {@see QuerySpec},
 * leaving the base query untouched for reuse across operations.
 *
 * @template T of EntityInterface
 */
final readonly class EntityQuery
{
    /**
     * @param RepositoryInterface<T> $repository
     */
    private function __construct(
        private RepositoryInterface $repository,
        private QuerySpec $spec,
    ) {
    }

    /**
     * Starts a query bound to `$repository`, optionally seeded with a reusable {@see QuerySpec}.
     *
     * @template E of EntityInterface
     *
     * @param RepositoryInterface<E> $repository
     *
     * @return self<E>
     */
    public static function of(RepositoryInterface $repository, ?QuerySpec $spec = null): self
    {
        return new self($repository, $spec ?? QuerySpec::create());
    }

    /**
     * Composes an additional {@see QuerySpec} onto this query.
     *
     * @return self<T>
     */
    public function matching(QuerySpec $spec): self
    {
        return new self($this->repository, $this->spec->merge($spec));
    }

    /**
     * Filters to entities whose `$field` strictly equals `$value`.
     *
     * @return self<T>
     */
    public function whereEq(string $field, mixed $value): self
    {
        return new self($this->repository, $this->spec->whereEq($field, $value));
    }

    /**
     * Filters to entities whose `$field` is absent or does not strictly equal `$value`.
     *
     * @return self<T>
     */
    public function whereNot(string $field, mixed $value): self
    {
        return new self($this->repository, $this->spec->whereNot($field, $value));
    }

    /**
     * Filters to entities whose `$field` matches at least one value in `$values`.
     *
     * @param list<mixed> $values
     *
     * @return self<T>
     */
    public function whereIn(string $field, array $values): self
    {
        return new self($this->repository, $this->spec->whereIn($field, $values));
    }

    /**
     * Filters to entities whose `$field` matches none of `$values`.
     *
     * @param list<mixed> $values
     *
     * @return self<T>
     */
    public function whereNotIn(string $field, array $values): self
    {
        return new self($this->repository, $this->spec->whereNotIn($field, $values));
    }

    /**
     * Filters to entities whose scalar `$field` is strictly greater than `$value`.
     *
     * @return self<T>
     */
    public function whereGt(string $field, int|float|string $value): self
    {
        return new self($this->repository, $this->spec->whereGt($field, $value));
    }

    /**
     * Filters to entities whose scalar `$field` is greater than or equal to `$value`.
     *
     * @return self<T>
     */
    public function whereGte(string $field, int|float|string $value): self
    {
        return new self($this->repository, $this->spec->whereGte($field, $value));
    }

    /**
     * Filters to entities whose scalar `$field` is strictly less than `$value`.
     *
     * @return self<T>
     */
    public function whereLt(string $field, int|float|string $value): self
    {
        return new self($this->repository, $this->spec->whereLt($field, $value));
    }

    /**
     * Filters to entities whose scalar `$field` is less than or equal to `$value`.
     *
     * @return self<T>
     */
    public function whereLte(string $field, int|float|string $value): self
    {
        return new self($this->repository, $this->spec->whereLte($field, $value));
    }

    /**
     * Filters to entities whose scalar `$field` falls within `[$min, $max]` inclusive.
     *
     * @return self<T>
     */
    public function whereBetween(string $field, int|float|string $min, int|float|string $max): self
    {
        return new self($this->repository, $this->spec->whereBetween($field, $min, $max));
    }

    /**
     * Filters to entities whose string `$field` contains `$needle`.
     *
     * @return self<T>
     */
    public function whereContains(string $field, string $needle, bool $caseSensitive = false): self
    {
        return new self($this->repository, $this->spec->whereContains($field, $needle, $caseSensitive));
    }

    /**
     * Filters to entities whose string `$field` starts with `$prefix`.
     *
     * @return self<T>
     */
    public function whereStartsWith(string $field, string $prefix, bool $caseSensitive = false): self
    {
        return new self($this->repository, $this->spec->whereStartsWith($field, $prefix, $caseSensitive));
    }

    /**
     * Filters to entities whose string `$field` ends with `$suffix`.
     *
     * @return self<T>
     */
    public function whereEndsWith(string $field, string $suffix, bool $caseSensitive = false): self
    {
        return new self($this->repository, $this->spec->whereEndsWith($field, $suffix, $caseSensitive));
    }

    /**
     * Filters to entities where `$field` is absent or `null`.
     *
     * @return self<T>
     */
    public function whereNull(string $field): self
    {
        return new self($this->repository, $this->spec->whereNull($field));
    }

    /**
     * Filters to entities where `$field` is present and non-null.
     *
     * @return self<T>
     */
    public function whereNotNull(string $field): self
    {
        return new self($this->repository, $this->spec->whereNotNull($field));
    }

    /**
     * Adds a custom entity predicate.
     *
     * @param Closure(T): bool $predicate
     *
     * @return self<T>
     */
    public function where(Closure $predicate): self
    {
        $wrapped = static function (EntityInterface $entity) use ($predicate): bool {
            /** @var T $typed */
            $typed = $entity;

            return $predicate($typed);
        };

        return new self($this->repository, $this->spec->where($wrapped));
    }

    /**
     * Appends a deterministic sort clause.
     *
     * @return self<T>
     */
    public function orderBy(string $field, SortDirection $direction = SortDirection::Asc): self
    {
        return new self($this->repository, $this->spec->orderBy($field, $direction));
    }

    /**
     * Sets the maximum number of entities returned by {@see self::get()}.
     *
     * @return self<T>
     */
    public function limit(?int $limit): self
    {
        return new self($this->repository, $this->spec->limit($limit));
    }

    /**
     * Sets the number of sorted matching entities skipped by {@see self::get()}.
     *
     * @return self<T>
     */
    public function offset(int $offset): self
    {
        return new self($this->repository, $this->spec->offset($offset));
    }

    /**
     * Returns the underlying immutable {@see QuerySpec}.
     */
    public function spec(): QuerySpec
    {
        return $this->spec;
    }

    /**
     * Executes the query and returns matching entities after sorting and offset/limit slicing.
     *
     * @return list<T>
     */
    public function get(): array
    {
        return $this->spec->apply($this->repository->all());
    }

    /**
     * Returns the first matching entity after sorting and offset, or `null` when none match.
     *
     * @return T|null
     */
    public function first(): ?EntityInterface
    {
        $slice = $this->spec->limit(1)->apply($this->repository->all());

        return $slice[0] ?? null;
    }

    /**
     * Counts all entities matching this query's predicates (ignoring offset and limit).
     */
    public function count(): int
    {
        $total = 0;
        foreach ($this->repository->all() as $entity) {
            if ($this->spec->matches($entity)) {
                ++$total;
            }
        }

        return $total;
    }

    /**
     * Returns whether at least one entity matches this query's predicates.
     */
    public function exists(): bool
    {
        foreach ($this->repository->all() as $entity) {
            if ($this->spec->matches($entity)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Executes the query and returns a {@see PageResult} with total count and cursor metadata.
     *
     * @return PageResult<T>
     */
    public function paginate(int $limit, int $offset = 0): PageResult
    {
        if ($limit < 0) {
            throw FilteredQueryException::negativeLimit($limit);
        }
        if ($offset < 0) {
            throw FilteredQueryException::negativeOffset($offset);
        }

        $ordered = $this->spec->filterAndSort($this->repository->all());
        $items = \array_slice($ordered, $offset, $limit);

        return new PageResult($items, \count($ordered), $limit, $offset);
    }

    /**
     * Groups matching sorted entities by the string representation of `$field`.
     *
     * @return array<string, list<T>>
     */
    public function groupBy(string $field): array
    {
        if (trim($field) === '') {
            throw FilteredQueryException::emptyField();
        }

        $grouped = [];
        foreach ($this->spec->apply($this->repository->all()) as $entity) {
            $row = $entity->toArray();
            $raw = $row[$field] ?? null;
            $key = self::groupKey($raw);
            $grouped[$key][] = $entity;
        }

        return $grouped;
    }

    private static function groupKey(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (\is_int($value) || \is_float($value) || \is_string($value)) {
            return (string) $value;
        }

        return '';
    }
}
