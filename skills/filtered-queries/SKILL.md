---
name: milpa-filtered-queries
description: Use milpa/filtered-queries for zero-ORM filtered queries, exclusions, sorting, pagination, reusable QuerySpec composition, and natural-key uniqueness over milpa/data repositories.
---

# Using `milpa/filtered-queries`

When a plugin needs exclusions (`whereNot`, `whereNotIn`), ranges, text search, sorting, pagination, or natural-key uniqueness over a `milpa/data` repository, compose an immutable `EntityQuery` or `UniqueIndex` instead of hand-rolling loops in every operation.

## 1. Filter, sort, and paginate with `EntityQuery`

```php
use Milpa\FilteredQueries\EntityQuery;
use Milpa\FilteredQueries\SortDirection;

$page = EntityQuery::of($this->repository)
    ->whereNot('status', 'closed')
    ->whereContains('name', $search)
    ->orderBy('created_at', SortDirection::Desc)
    ->paginate(limit: 20, offset: 0);
```

## 2. Share reusable rules with immutable `QuerySpec`

```php
use Milpa\FilteredQueries\QuerySpec;

$base = QuerySpec::create()->whereNotIn('status', ['closed', 'archived']);
$extended = $base->whereGte('priority', 2)->orderBy('priority', SortDirection::Desc);
$items = EntityQuery::of($this->repository, $extended)->get();
```

## 3. Enforce natural-key uniqueness with `UniqueIndex`

```php
use Milpa\FilteredQueries\UniqueIndex;

$index = UniqueIndex::onField($this->repository, 'code');
$check = $index->assertAvailable($code);
if (!$check->ok) {
    return $check->toResponse();
}

$found = $index->find($code);
```
