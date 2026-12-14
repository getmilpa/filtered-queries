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

/**
 * Immutable, Open/Closed specification of predicates, deterministic multi-key sorting, and slice bounds
 * evaluated against {@see EntityInterface} collections.
 *
 * Every builder method returns a fresh instance without mutating the base specification, so shared domain
 * query rules can be defined once and extended safely via chaining or {@see self::merge()}.
 */
final readonly class QuerySpec
{
    /**
     * @param list<Closure(EntityInterface, array<string, mixed>): bool> $predicates
     * @param list<array{field: string, direction: SortDirection}>       $sorts
     */
    private function __construct(
        private array $predicates = [],
        private array $sorts = [],
        private ?int $limit = null,
        private int $offset = 0,
    ) {
    }

    /**
     * Starts an empty specification that matches every entity in repository insertion order.
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * Matches entities whose `$field` strictly equals `$value` (unwrapping {@see BackedEnum} values).
     */
    public function whereEq(string $field, mixed $value): self
    {
        self::assertField($field);
        $expected = self::unwrap($value);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => \array_key_exists($field, $row)
                && self::unwrap($row[$field]) === $expected,
        );
    }

    /**
     * Matches entities whose `$field` is absent or does not strictly equal `$value`.
     */
    public function whereNot(string $field, mixed $value): self
    {
        self::assertField($field);
        $excluded = self::unwrap($value);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => !\array_key_exists($field, $row)
                || self::unwrap($row[$field]) !== $excluded,
        );
    }

    /**
     * Matches entities whose `$field` strictly equals at least one value in `$values`.
     *
     * @param list<mixed> $values
     */
    public function whereIn(string $field, array $values): self
    {
        self::assertField($field);
        $allowed = array_map(self::unwrap(...), $values);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => \array_key_exists($field, $row)
                && \in_array(self::unwrap($row[$field]), $allowed, true),
        );
    }

    /**
     * Matches entities whose `$field` is absent or does not strictly equal any value in `$values`.
     *
     * @param list<mixed> $values
     */
    public function whereNotIn(string $field, array $values): self
    {
        self::assertField($field);
        $excluded = array_map(self::unwrap(...), $values);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => !\array_key_exists($field, $row)
                || !\in_array(self::unwrap($row[$field]), $excluded, true),
        );
    }

    /**
     * Matches entities whose scalar `$field` compares strictly greater than `$value`.
     */
    public function whereGt(string $field, int|float|string $value): self
    {
        return $this->withComparison($field, $value, static fn (int $cmp): bool => $cmp > 0);
    }

    /**
     * Matches entities whose scalar `$field` compares greater than or equal to `$value`.
     */
    public function whereGte(string $field, int|float|string $value): self
    {
        return $this->withComparison($field, $value, static fn (int $cmp): bool => $cmp >= 0);
    }

    /**
     * Matches entities whose scalar `$field` compares strictly less than `$value`.
     */
    public function whereLt(string $field, int|float|string $value): self
    {
        return $this->withComparison($field, $value, static fn (int $cmp): bool => $cmp < 0);
    }

    /**
     * Matches entities whose scalar `$field` compares less than or equal to `$value`.
     */
    public function whereLte(string $field, int|float|string $value): self
    {
        return $this->withComparison($field, $value, static fn (int $cmp): bool => $cmp <= 0);
    }

    /**
     * Matches entities whose scalar `$field` falls within `[$min, $max]` inclusive.
     */
    public function whereBetween(string $field, int|float|string $min, int|float|string $max): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static function (EntityInterface $entity, array $row) use ($field, $min, $max): bool {
                if (!\array_key_exists($field, $row)) {
                    return false;
                }
                $actual = self::unwrap($row[$field]);
                $low = self::compareScalars($actual, $min);
                $high = self::compareScalars($actual, $max);

                return $low !== null && $high !== null && $low >= 0 && $high <= 0;
            },
        );
    }

    /**
     * Matches entities whose string `$field` contains `$needle` (UTF-8 case-insensitive by default).
     */
    public function whereContains(string $field, string $needle, bool $caseSensitive = false): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static function (EntityInterface $entity, array $row) use ($field, $needle, $caseSensitive): bool {
                $actual = \array_key_exists($field, $row) ? self::unwrap($row[$field]) : null;
                if (!\is_string($actual)) {
                    return false;
                }
                if ($caseSensitive) {
                    return str_contains($actual, $needle);
                }

                return str_contains(mb_strtolower($actual, 'UTF-8'), mb_strtolower($needle, 'UTF-8'));
            },
        );
    }

    /**
     * Matches entities whose string `$field` starts with `$prefix` (UTF-8 case-insensitive by default).
     */
    public function whereStartsWith(string $field, string $prefix, bool $caseSensitive = false): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static function (EntityInterface $entity, array $row) use ($field, $prefix, $caseSensitive): bool {
                $actual = \array_key_exists($field, $row) ? self::unwrap($row[$field]) : null;
                if (!\is_string($actual)) {
                    return false;
                }
                if ($caseSensitive) {
                    return str_starts_with($actual, $prefix);
                }

                return str_starts_with(mb_strtolower($actual, 'UTF-8'), mb_strtolower($prefix, 'UTF-8'));
            },
        );
    }

    /**
     * Matches entities whose string `$field` ends with `$suffix` (UTF-8 case-insensitive by default).
     */
    public function whereEndsWith(string $field, string $suffix, bool $caseSensitive = false): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static function (EntityInterface $entity, array $row) use ($field, $suffix, $caseSensitive): bool {
                $actual = \array_key_exists($field, $row) ? self::unwrap($row[$field]) : null;
                if (!\is_string($actual)) {
                    return false;
                }
                if ($caseSensitive) {
                    return str_ends_with($actual, $suffix);
                }

                return str_ends_with(mb_strtolower($actual, 'UTF-8'), mb_strtolower($suffix, 'UTF-8'));
            },
        );
    }

    /**
     * Matches entities where `$field` is absent or `null`.
     */
    public function whereNull(string $field): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => !\array_key_exists($field, $row) || $row[$field] === null,
        );
    }

    /**
     * Matches entities where `$field` is present and not `null`.
     */
    public function whereNotNull(string $field): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => \array_key_exists($field, $row) && $row[$field] !== null,
        );
    }

    /**
     * Adds a custom entity predicate to this specification.
     *
     * @param Closure(EntityInterface): bool $predicate
     */
    public function where(Closure $predicate): self
    {
        return $this->withPredicate(
            static fn (EntityInterface $entity, array $row): bool => $predicate($entity),
        );
    }

    /**
     * Appends a deterministic sort clause; ties fall through to later clauses and then insertion order.
     */
    public function orderBy(string $field, SortDirection $direction = SortDirection::Asc): self
    {
        self::assertField($field);
        $sorts = $this->sorts;
        $sorts[] = ['field' => $field, 'direction' => $direction];

        return new self($this->predicates, $sorts, $this->limit, $this->offset);
    }

    /**
     * Sets the maximum number of entities returned by {@see self::apply()} (`null` removes the limit).
     */
    public function limit(?int $limit): self
    {
        if ($limit !== null && $limit < 0) {
            throw FilteredQueryException::negativeLimit($limit);
        }

        return new self($this->predicates, $this->sorts, $limit, $this->offset);
    }

    /**
     * Sets the number of matching sorted entities skipped by {@see self::apply()}.
     */
    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw FilteredQueryException::negativeOffset($offset);
        }

        return new self($this->predicates, $this->sorts, $this->limit, $offset);
    }

    /**
     * Composes this specification with `$other` without mutating either instance.
     */
    public function merge(self $other): self
    {
        return new self(
            [...$this->predicates, ...$other->predicates],
            [...$this->sorts, ...$other->sorts],
            $other->limit ?? $this->limit,
            $other->offset !== 0 ? $other->offset : $this->offset,
        );
    }

    /**
     * Evaluates all predicates against a single `$entity`.
     */
    public function matches(EntityInterface $entity): bool
    {
        if ($this->predicates === []) {
            return true;
        }
        $row = $entity->toArray();
        foreach ($this->predicates as $predicate) {
            if (!$predicate($entity, $row)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Filters and sorts `$entities` without applying {@see self::$offset} or {@see self::$limit}.
     *
     * @template T of EntityInterface
     *
     * @param list<T> $entities
     *
     * @return list<T>
     */
    public function filterAndSort(array $entities): array
    {
        /** @var list<array{index: int, entity: T, row: array<string, mixed>}> $matched */
        $matched = [];
        foreach ($entities as $index => $entity) {
            $row = ($this->predicates !== [] || $this->sorts !== []) ? $entity->toArray() : [];
            $ok = true;
            foreach ($this->predicates as $predicate) {
                if (!$predicate($entity, $row)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $matched[] = ['index' => $index, 'entity' => $entity, 'row' => $row];
            }
        }

        if ($this->sorts !== []) {
            $sorts = $this->sorts;
            usort($matched, static function (array $left, array $right) use ($sorts): int {
                foreach ($sorts as $sort) {
                    $field = $sort['field'];
                    $a = \array_key_exists($field, $left['row']) ? self::unwrap($left['row'][$field]) : null;
                    $b = \array_key_exists($field, $right['row']) ? self::unwrap($right['row'][$field]) : null;

                    if ($a === null && $b === null) {
                        continue;
                    }
                    if ($a === null) {
                        return 1; // Nulls sort last deterministically.
                    }
                    if ($b === null) {
                        return -1;
                    }

                    $cmp = self::compareForSort($a, $b);
                    if ($cmp !== 0) {
                        return $sort['direction'] === SortDirection::Desc ? -$cmp : $cmp;
                    }
                }

                return $left['index'] <=> $right['index'];
            });
        }

        $result = [];
        foreach ($matched as $entry) {
            $result[] = $entry['entity'];
        }

        return $result;
    }

    /**
     * Filters, sorts, and slices `$entities` according to this specification.
     *
     * @template T of EntityInterface
     *
     * @param list<T> $entities
     *
     * @return list<T>
     */
    public function apply(array $entities): array
    {
        $ordered = $this->filterAndSort($entities);

        if ($this->offset === 0 && $this->limit === null) {
            return $ordered;
        }

        return \array_slice($ordered, $this->offset, $this->limit);
    }

    /**
     * Returns the configured limit, or `null` when unbounded.
     */
    public function getLimit(): ?int
    {
        return $this->limit;
    }

    /**
     * Returns the configured offset.
     */
    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * Whether this specification carries no predicates, sort clauses, limit, or offset.
     */
    public function isEmpty(): bool
    {
        return $this->predicates === []
            && $this->sorts === []
            && $this->limit === null
            && $this->offset === 0;
    }

    /**
     * @param Closure(EntityInterface, array<string, mixed>): bool $predicate
     */
    private function withPredicate(Closure $predicate): self
    {
        $predicates = $this->predicates;
        $predicates[] = $predicate;

        return new self($predicates, $this->sorts, $this->limit, $this->offset);
    }

    /**
     * @param Closure(int): bool $evaluator
     */
    private function withComparison(string $field, int|float|string $target, Closure $evaluator): self
    {
        self::assertField($field);

        return $this->withPredicate(
            static function (EntityInterface $entity, array $row) use ($field, $target, $evaluator): bool {
                if (!\array_key_exists($field, $row)) {
                    return false;
                }
                $cmp = self::compareScalars(self::unwrap($row[$field]), $target);

                return $cmp !== null && $evaluator($cmp);
            },
        );
    }

    private static function assertField(string $field): void
    {
        if (trim($field) === '') {
            throw FilteredQueryException::emptyField();
        }
    }

    private static function unwrap(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    private static function compareScalars(mixed $actual, int|float|string $target): ?int
    {
        if ((\is_int($actual) || \is_float($actual)) && (\is_int($target) || \is_float($target))) {
            return $actual <=> $target;
        }
        if (\is_string($actual) && \is_string($target)) {
            return strcmp($actual, $target);
        }

        return null;
    }

    private static function compareForSort(mixed $a, mixed $b): int
    {
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return $a <=> $b;
        }
        if (\is_bool($a) && \is_bool($b)) {
            return (int) $a <=> (int) $b;
        }
        if (\is_string($a) && \is_string($b)) {
            return strcmp($a, $b);
        }

        return strcmp(self::stringifyForSort($a), self::stringifyForSort($b));
    }

    private static function stringifyForSort(mixed $value): string
    {
        if (\is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value) ?: '';
    }
}
