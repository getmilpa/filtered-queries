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
 * Natural-key lookup and uniqueness guard over any {@see RepositoryInterface}.
 *
 * Normalizes keys consistently (trimmed and UTF-8 case-insensitive by default), supports self-exclusion
 * during updates via `$exceptId`, and answers duplicate collisions with a typed {@see UniquenessResult}.
 *
 * @template T of EntityInterface
 */
final readonly class UniqueIndex
{
    /**
     * @param RepositoryInterface<T> $repository      source repository
     * @param Closure(T): ?string    $keyOf           extracts the raw natural key from an entity
     * @param bool                   $caseInsensitive whether lookups compare keys case-insensitively (UTF-8)
     * @param bool                   $trim            whether leading and trailing whitespace is trimmed
     */
    public function __construct(
        private RepositoryInterface $repository,
        private Closure $keyOf,
        private bool $caseInsensitive = true,
        private bool $trim = true,
    ) {
    }

    /**
     * Builds a unique index backed by a single field from {@see EntityInterface::toArray()}.
     *
     * @template E of EntityInterface
     *
     * @param RepositoryInterface<E> $repository
     *
     * @return self<E>
     */
    public static function onField(
        RepositoryInterface $repository,
        string $field,
        bool $caseInsensitive = true,
        bool $trim = true,
    ): self {
        if (trim($field) === '') {
            throw FilteredQueryException::emptyField();
        }

        return new self(
            $repository,
            static function (EntityInterface $entity) use ($field): ?string {
                $row = $entity->toArray();
                if (!\array_key_exists($field, $row) || $row[$field] === null) {
                    return null;
                }
                $value = $row[$field];
                if ($value instanceof BackedEnum) {
                    return (string) $value->value;
                }
                if (\is_string($value) || \is_int($value)) {
                    return (string) $value;
                }

                return null;
            },
            $caseInsensitive,
            $trim,
        );
    }

    /**
     * Normalizes `$key` using this index's trim and case-folding settings.
     */
    public function normalize(string $key): string
    {
        $normalized = $this->trim ? trim($key) : $key;

        return $this->caseInsensitive ? mb_strtolower($normalized, 'UTF-8') : $normalized;
    }

    /**
     * Finds the first stored entity matching normalized `$key`, or `null` when absent or empty.
     *
     * @return T|null
     */
    public function find(string $key): ?EntityInterface
    {
        $target = $this->normalize($key);
        if ($target === '') {
            return null;
        }

        foreach ($this->repository->all() as $entity) {
            $raw = ($this->keyOf)($entity);
            if ($raw === null) {
                continue;
            }
            if ($this->normalize($raw) === $target) {
                return $entity;
            }
        }

        return null;
    }

    /**
     * Checks whether any stored entity (excluding `$exceptId` when provided) holds normalized `$key`.
     */
    public function exists(string $key, int|string|null $exceptId = null): bool
    {
        return $this->findConflict($key, $exceptId) !== null;
    }

    /**
     * Asserts that `$key` is non-empty and not held by another stored entity, returning a typed {@see UniquenessResult}.
     *
     * @return UniquenessResult<T>
     */
    public function assertAvailable(
        string $key,
        int|string|null $exceptId = null,
        ?string $message = null,
    ): UniquenessResult {
        $normalized = $this->normalize($key);
        if ($normalized === '') {
            throw FilteredQueryException::emptyKey();
        }

        $conflict = $this->findConflict($key, $exceptId);
        if ($conflict !== null) {
            return UniquenessResult::conflict($normalized, $conflict, $message);
        }

        return UniquenessResult::available($normalized);
    }

    /**
     * Builds an associative map of normalized natural keys to their stored entities.
     *
     * @param bool $strict when true, throws {@see FilteredQueryException::duplicateKey()} if two stored entities collide
     *
     * @return array<string, T>
     */
    public function map(bool $strict = false): array
    {
        $indexed = [];
        foreach ($this->repository->all() as $entity) {
            $raw = ($this->keyOf)($entity);
            if ($raw === null) {
                continue;
            }
            $normalized = $this->normalize($raw);
            if ($normalized === '') {
                continue;
            }
            if ($strict && \array_key_exists($normalized, $indexed)) {
                throw FilteredQueryException::duplicateKey($normalized);
            }
            $indexed[$normalized] = $entity;
        }

        return $indexed;
    }

    /**
     * @return T|null
     */
    private function findConflict(string $key, int|string|null $exceptId): ?EntityInterface
    {
        $target = $this->normalize($key);
        if ($target === '') {
            return null;
        }

        foreach ($this->repository->all() as $entity) {
            if ($exceptId !== null && $entity->id() === $exceptId) {
                continue;
            }
            $raw = ($this->keyOf)($entity);
            if ($raw === null) {
                continue;
            }
            if ($this->normalize($raw) === $target) {
                return $entity;
            }
        }

        return null;
    }
}
