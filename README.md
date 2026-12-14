<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa Filtered Queries

> Zero-ORM **filtered queries**, **deterministic sorting**, **pagination**, reusable **`QuerySpec`** composition, and **natural-key uniqueness (`UniqueIndex`)** for Milpa, built on **`milpa/data`**. Works uniformly over `FileRepository`, `SqliteRepository`, `MysqlRepository`, and `InMemoryRepository` — zero ORM, zero migrations, PHPStan Level 8 clean.

[![CI](https://github.com/getmilpa/filtered-queries/actions/workflows/ci.yml/badge.svg)](https://github.com/getmilpa/filtered-queries/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/milpa/filtered-queries.svg)](https://packagist.org/packages/milpa/filtered-queries)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.3-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-API%20reference-blue.svg)](https://getmilpa.github.io/filtered-queries/)

`milpa/data` deliberately keeps `RepositoryInterface::query(array $criteria)` equality-only so every backend stays small and predictable. When a plugin needs exclusions (`whereNot`, `whereNotIn`), ranges, text search, multi-key stable sorting, bounded pagination with totals, grouping, or case-insensitive natural-key uniqueness, `milpa/filtered-queries` provides those primitives once as immutable value objects over any `RepositoryInterface<T>`.

## Install

```bash
composer require milpa/filtered-queries
```

Because it declares `type: milpa-capability` and `extra.milpa.capability`, it also installs through Milpa's governed path:

```bash
php bin/coa capabilities:enable filtered-queries
```

## Quick example

```php
use Milpa\Data\FileRepository;
use Milpa\FilteredQueries\EntityQuery;
use Milpa\FilteredQueries\QuerySpec;
use Milpa\FilteredQueries\SortDirection;
use Milpa\FilteredQueries\UniqueIndex;

$repo = new FileRepository('/var/data/<collection>.json', Item::class);

// Exclude states, filter by range/text, sort deterministically, and paginate with total count:
$page = EntityQuery::of($repo)
    ->whereNot('status', 'closed')
    ->whereGte('priority', 2)
    ->whereContains('name', 'alpha')
    ->orderBy('priority', SortDirection::Desc)
    ->orderBy('id', SortDirection::Asc)
    ->paginate(limit: 10, offset: 0);

// $page->items, $page->total, $page->hasMore, $page->toArray()

// Reusable immutable QuerySpec (Open/Closed composition):
$openOnly = QuerySpec::create()->whereNotIn('status', ['closed', 'archived']);
$highPriorityOpen = $openOnly->whereGte('priority', 3);
$results = EntityQuery::of($repo, $highPriorityOpen)->get();

// Natural-key lookup and uniqueness guard (case-insensitive + trimmed by default):
$byCode = UniqueIndex::onField($repo, 'code');
$check = $byCode->assertAvailable($code);
if (!$check->ok) {
    return $check->toResponse();
}

$existing = $byCode->find($code);
```

## API overview

### Filtering & composition (`QuerySpec` / `EntityQuery`)

| Method | Semantics |
|---|---|
| `whereEq($field, $value)` / `whereNot($field, $value)` | Strict equality / inequality on `toArray()[$field]` (unwraps `BackedEnum` values) |
| `whereIn($field, $values)` / `whereNotIn($field, $values)` | Strict set membership / exclusion |
| `whereGt` / `whereGte` / `whereLt` / `whereLte` / `whereBetween` | Type-safe scalar range comparisons (numeric or lexicographic string / ISO-8601) |
| `whereContains` / `whereStartsWith` / `whereEndsWith` | UTF-8 substring/prefix/suffix matching (case-insensitive by default) |
| `whereNull($field)` / `whereNotNull($field)` | Explicit null or missing-key check |
| `where(Closure $predicate)` | Custom typed predicate `fn (EntityInterface $e): bool` |
| `orderBy($field, SortDirection $dir = Asc)` | Multi-key deterministic stable sort (nulls last, ties preserve insertion order) |
| `limit(?int $n)` / `offset(int $n)` | Bounded slice with fail-closed validation on negative bounds |
| `merge(QuerySpec $other)` / `matching(QuerySpec $spec)` | Immutable Open/Closed spec composition |

### Terminal reads (`EntityQuery`)

| Method | Returns |
|---|---|
| `get()` | `list<T>` matching entities after sorting and offset/limit |
| `first()` | `?T` first matching entity (or `null`) |
| `count()` | `int` total matching entities (ignoring limit/offset) |
| `exists()` | `bool` whether at least one matching entity exists |
| `paginate(int $limit, int $offset = 0)` | `PageResult<T>` (`items`, `total`, `limit`, `offset`, `hasMore`, `toArray()`) |
| `groupBy(string $field)` | `array<string, list<T>>` grouped by field value in sorted order |

### Natural-key lookup & uniqueness (`UniqueIndex`)

| Method | Returns |
|---|---|
| `UniqueIndex::onField($repo, $field, $caseInsensitive = true, $trim = true)` | Field-backed natural-key index |
| `find(string $key)` | `?T` entity matching normalized key |
| `exists(string $key, int\|string\|null $exceptId = null)` | `bool` collision check (optionally excluding the entity being updated) |
| `assertAvailable(string $key, int\|string\|null $exceptId = null, ?string $message = null)` | `UniquenessResult<T>` (`ok`, `key`, `existing`, `error`, `toResponse()`) |
| `map(bool $strict = false)` | `array<string, T>` normalized key map (`$strict = true` throws on stored duplicates) |

## What lives where

| Layer | Package | Owns |
|---|---|---|
| Persistence | [`milpa/data`](https://packagist.org/packages/milpa/data) | `EntityInterface` and `RepositoryInterface` (`File`, `Sqlite`, `Mysql`, `InMemory`) — equality-only storage, zero ORM. |
| **Zero-ORM filtered queries** | **`milpa/filtered-queries`** (this package) | Immutable `QuerySpec`, fluent `EntityQuery`, `PageResult`, and `UniqueIndex` over any `milpa/data` repository. |
| Zero-ORM state machine | [`milpa/state-machine`](https://packagist.org/packages/milpa/state-machine) | Declarative state graphs, terminal states, transition guards, and atomic `StateRunner`. |
| Your app | your plugins / operations | Domain entities, reusable specs, and governed operations calling `EntityQuery` / `UniqueIndex`. |

## Requirements

- PHP **≥ 8.3**
- [`milpa/data`](https://packagist.org/packages/milpa/data) **≥ 0.3 < 1.0**
- Nothing else — zero ORM, zero database driver, zero framework runtime coupling

## Documentation

**Full API reference: [getmilpa.github.io/filtered-queries](https://getmilpa.github.io/filtered-queries/)** —
generated straight from the source DocBlocks and dressed with the Milpa design system.

Bundled agent skill: [`skills/filtered-queries/SKILL.md`](skills/filtered-queries/SKILL.md).

## Contributing

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security
issues via [SECURITY.md](SECURITY.md), and note that this project follows a
[Code of Conduct](CODE_OF_CONDUCT.md).

## License

[Apache-2.0](LICENSE) © Rodrigo Vicente - TeamX Agency.

---

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=filtered-queries)**.
