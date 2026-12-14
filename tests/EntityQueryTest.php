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

namespace Milpa\FilteredQueries\Tests;

use Milpa\Data\InMemoryRepository;
use Milpa\FilteredQueries\EntityQuery;
use Milpa\FilteredQueries\FilteredQueryException;
use Milpa\FilteredQueries\QuerySpec;
use Milpa\FilteredQueries\SortDirection;
use Milpa\FilteredQueries\Tests\Fixtures\RecordEntity;
use Milpa\FilteredQueries\Tests\Fixtures\RecordStatus;
use PHPUnit\Framework\TestCase;

final class EntityQueryTest extends TestCase
{
    /** @return InMemoryRepository<RecordEntity> */
    private function seedRepository(): InMemoryRepository
    {
        /** @var InMemoryRepository<RecordEntity> $repo */
        $repo = new InMemoryRepository(RecordEntity::class);
        $repo->save(new RecordEntity(1, 'R-01', 'Alpha Core', 'open', 1, '2026-01-01', 'alice', true, ['x'], RecordStatus::Open));
        $repo->save(new RecordEntity(2, 'R-02', 'Beta Core', 'active', 3, '2026-01-03', null, false, ['y'], RecordStatus::Active));
        $repo->save(new RecordEntity(3, 'R-03', 'Gamma Edge', 'closed', 2, '2026-01-02', 'bob', true, [], RecordStatus::Closed));
        $repo->save(new RecordEntity(4, 'R-04', 'Alpha Edge', 'open', 4, '2026-01-04', 'alice', false, ['z']));

        return $repo;
    }

    public function testFluentQueryMethodsAreImmutableAndDelegateCleanly(): void
    {
        $repo = $this->seedRepository();
        $base = EntityQuery::of($repo);

        $filtered = $base
            ->whereNot('status', 'closed')
            ->whereIn('status', ['open', 'active'])
            ->whereNotIn('code', ['R-99'])
            ->whereGte('priority', 1)
            ->whereLte('priority', 4)
            ->whereGt('priority', 0)
            ->whereLt('priority', 5)
            ->whereBetween('created_at', '2026-01-01', '2026-01-04')
            ->whereContains('name', 'alpha')
            ->whereStartsWith('name', 'alpha')
            ->whereEndsWith('name', 'edge')
            ->whereNotNull('owner')
            ->where(static fn (RecordEntity $r): bool => $r->id === 4)
            ->orderBy('priority', SortDirection::Desc)
            ->limit(5)
            ->offset(0);

        // Base query stays empty:
        self::assertTrue($base->spec()->isEmpty());
        self::assertCount(4, $base->get());

        self::assertFalse($filtered->spec()->isEmpty());
        self::assertSame(1, $filtered->count());
        self::assertTrue($filtered->exists());
        self::assertSame(4, $filtered->first()?->id);
        self::assertCount(1, $filtered->get());

        // Null and non-matching branches:
        $onlyNullOwner = $base->whereNull('owner')->whereEq('status', 'active');
        self::assertSame(2, $onlyNullOwner->first()?->id);
        self::assertFalse($base->whereEq('status', 'nonexistent')->exists());
        self::assertNull($base->whereEq('status', 'nonexistent')->first());

        // Matching reusable QuerySpec:
        $spec = QuerySpec::create()->whereEq('owner', 'alice')->orderBy('priority', SortDirection::Asc);
        $matched = $base->matching($spec)->get();
        self::assertSame([1, 4], array_map(static fn (RecordEntity $r): int|string|null => $r->id, $matched));
    }

    public function testPaginateReturnsAccurateTotalHasMoreAndSerialization(): void
    {
        $repo = $this->seedRepository();

        $page1 = EntityQuery::of($repo)
            ->whereNot('status', 'closed')
            ->orderBy('priority', SortDirection::Desc)
            ->paginate(limit: 2, offset: 0);

        self::assertSame(3, $page1->total);
        self::assertSame(2, $page1->count());
        self::assertFalse($page1->isEmpty());
        self::assertTrue($page1->hasMore);
        self::assertSame([4, 2], array_map(static fn (RecordEntity $r): int|string|null => $r->id, $page1->items));

        $payload = $page1->toArray();
        self::assertSame(3, $payload['total']);
        self::assertSame(2, $payload['limit']);
        self::assertSame(0, $payload['offset']);
        self::assertTrue($payload['has_more']);
        self::assertSame('R-04', $payload['items'][0]['code']);

        $mapped = $page1->toArray(static fn (RecordEntity $r): array => ['code' => $r->code]);
        self::assertSame([['code' => 'R-04'], ['code' => 'R-02']], $mapped['items']);

        $page2 = EntityQuery::of($repo)
            ->whereNot('status', 'closed')
            ->orderBy('priority', SortDirection::Desc)
            ->paginate(limit: 2, offset: 2);

        self::assertSame(3, $page2->total);
        self::assertSame(1, $page2->count());
        self::assertFalse($page2->hasMore);
        self::assertSame([1], array_map(static fn (RecordEntity $r): int|string|null => $r->id, $page2->items));

        $emptyPage = EntityQuery::of($repo)->whereEq('status', 'none')->paginate(limit: 10);
        self::assertTrue($emptyPage->isEmpty());
        self::assertFalse($emptyPage->hasMore);
    }

    public function testPaginateRejectsNegativeBounds(): void
    {
        $repo = $this->seedRepository();

        try {
            EntityQuery::of($repo)->paginate(-1);
            self::fail('Expected negative limit exception.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('-1', $e->getMessage());
        }

        try {
            EntityQuery::of($repo)->paginate(10, -2);
            self::fail('Expected negative offset exception.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('-2', $e->getMessage());
        }
    }

    public function testGroupByCoversStringsEnumsBoolsNullsAndArrays(): void
    {
        $repo = $this->seedRepository();

        $byStatus = EntityQuery::of($repo)->orderBy('id', SortDirection::Asc)->groupBy('status');
        self::assertSame(['open', 'active', 'closed'], array_keys($byStatus));
        self::assertCount(2, $byStatus['open']);

        $byEnum = EntityQuery::of($repo)->groupBy('enum_status');
        self::assertArrayHasKey('open', $byEnum);
        self::assertArrayHasKey('', $byEnum);

        $byBool = EntityQuery::of($repo)->groupBy('featured');
        self::assertArrayHasKey('true', $byBool);
        self::assertArrayHasKey('false', $byBool);

        $byTags = EntityQuery::of($repo)->groupBy('tags');
        self::assertArrayHasKey('', $byTags);
        self::assertCount(4, $byTags['']);

        $this->expectException(FilteredQueryException::class);
        EntityQuery::of($repo)->groupBy('  ');
    }
}
