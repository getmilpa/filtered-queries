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

use Milpa\Data\EntityInterface;
use Milpa\FilteredQueries\FilteredQueryException;
use Milpa\FilteredQueries\QuerySpec;
use Milpa\FilteredQueries\SortDirection;
use Milpa\FilteredQueries\Tests\Fixtures\RecordEntity;
use Milpa\FilteredQueries\Tests\Fixtures\RecordStatus;
use PHPUnit\Framework\TestCase;

final class QuerySpecTest extends TestCase
{
    /** @return list<RecordEntity> */
    private function sampleEntities(): array
    {
        return [
            new RecordEntity(1, 'A-01', 'Alpha One', 'open', 1, '2026-01-01', 'alice', true, ['x'], RecordStatus::Open),
            new RecordEntity(2, 'B-02', 'Beta Two', 'active', 3, '2026-01-03', null, false, ['y', 'z'], RecordStatus::Active),
            new RecordEntity(3, 'C-03', 'Gamma Three', 'closed', 2, '2026-01-02', 'bob', true, [], RecordStatus::Closed),
            new RecordEntity(4, 'D-04', 'alpha Four', 'open', 3.5, '2026-01-04', null, false, ['a']),
        ];
    }

    public function testEmptySpecMatchesEverythingAndPreservesOrder(): void
    {
        $spec = QuerySpec::create();
        $entities = $this->sampleEntities();

        self::assertTrue($spec->isEmpty());
        self::assertNull($spec->getLimit());
        self::assertSame(0, $spec->getOffset());
        self::assertTrue($spec->matches($entities[0]));
        self::assertSame($entities, $spec->apply($entities));
    }

    public function testEqualityExclusionAndSetMembershipIncludingBackedEnum(): void
    {
        $entities = $this->sampleEntities();

        $eq = QuerySpec::create()->whereEq('status', RecordStatus::Open);
        self::assertFalse($eq->isEmpty());
        self::assertSame([1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $eq->apply($entities)));

        $notActive = QuerySpec::create()->whereNot('status', 'active');
        self::assertSame([1, 3, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $notActive->apply($entities)));

        $missingNot = QuerySpec::create()->whereNot('missing_field', 'x');
        self::assertCount(4, $missingNot->apply($entities));

        $in = QuerySpec::create()->whereIn('status', [RecordStatus::Active, 'closed']);
        self::assertSame([2, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $in->apply($entities)));

        $notIn = QuerySpec::create()->whereNotIn('status', ['closed', 'active']);
        self::assertSame([1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $notIn->apply($entities)));

        $missingNotIn = QuerySpec::create()->whereNotIn('enum_status', [RecordStatus::Open]);
        self::assertSame([2, 3, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $missingNotIn->apply($entities)));
    }

    public function testRangeComparisonsForNumbersStringsAndMismatchedTypes(): void
    {
        $entities = $this->sampleEntities();

        self::assertSame([2, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereGt('priority', 2)->apply($entities)));
        self::assertSame([2, 3, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereGte('priority', 2)->apply($entities)));
        self::assertSame([1], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereLt('priority', 2)->apply($entities)));
        self::assertSame([1, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereLte('priority', 2)->apply($entities)));
        self::assertSame([2, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereBetween('priority', 2, 3)->apply($entities)));

        // Lexicographic ISO-8601 string comparison:
        self::assertSame([2, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereBetween('created_at', '2026-01-02', '2026-01-03')->apply($entities)));

        // Type mismatch or missing field never coerces silently:
        self::assertSame([], QuerySpec::create()->whereGt('priority', '2')->apply($entities));
        self::assertSame([], QuerySpec::create()->whereGt('missing', 0)->apply($entities));
        self::assertSame([], QuerySpec::create()->whereBetween('missing', 0, 10)->apply($entities));
        self::assertSame([], QuerySpec::create()->whereBetween('owner', 'a', 'z')->apply([$entities[1]]));
    }

    public function testStringPredicatesCaseSensitiveAndInsensitiveAndNonStrings(): void
    {
        $entities = $this->sampleEntities();

        self::assertSame([1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereContains('name', 'ALPHA')->apply($entities)));
        self::assertSame([1], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereContains('name', 'Alpha', caseSensitive: true)->apply($entities)));
        self::assertSame([], QuerySpec::create()->whereContains('priority', '1')->apply($entities));

        self::assertSame([1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereStartsWith('name', 'alpha')->apply($entities)));
        self::assertSame([4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereStartsWith('name', 'alpha', caseSensitive: true)->apply($entities)));
        self::assertSame([], QuerySpec::create()->whereStartsWith('owner', 'a')->apply([$entities[1]]));

        self::assertSame([2], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereEndsWith('name', 'TWO')->apply($entities)));
        self::assertSame([2], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereEndsWith('name', 'Two', caseSensitive: true)->apply($entities)));
        self::assertSame([], QuerySpec::create()->whereEndsWith('owner', 'e')->apply([$entities[1]]));

        $utf8Entities = [
            new RecordEntity(10, 'U-10', 'ÁRBOL DE CAFÉ', 'open', 1, '2026-01-10'),
        ];
        self::assertSame([10], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereContains('name', 'árbol')->apply($utf8Entities)));
        self::assertSame([10], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereStartsWith('name', 'árbol')->apply($utf8Entities)));
        self::assertSame([10], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereEndsWith('name', 'café')->apply($utf8Entities)));
    }

    public function testNullCustomPredicateAndMatchesSingleEntity(): void
    {
        $entities = $this->sampleEntities();

        self::assertSame([2, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereNull('owner')->apply($entities)));
        self::assertSame([1, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereNotNull('owner')->apply($entities)));
        self::assertSame([4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), QuerySpec::create()->whereNull('enum_status')->apply($entities)));

        $custom = QuerySpec::create()->where(static fn (EntityInterface $e): bool => $e instanceof RecordEntity && $e->featured);
        self::assertTrue($custom->matches($entities[0]));
        self::assertFalse($custom->matches($entities[1]));
    }

    public function testDeterministicMultiKeySortNullsLastAndStability(): void
    {
        $entities = [
            new RecordEntity(1, 'A', 'first', 'open', 2, '2026-01-01', null, true, ['b']),
            new RecordEntity(2, 'B', 'second', 'open', 2, '2026-01-01', 'zoe', false, ['a']),
            new RecordEntity(3, 'C', 'third', 'open', 2, '2026-01-01', 'amy', true, ['c']),
            new RecordEntity(4, 'D', 'fourth', 'open', 1, '2026-01-01', null, false, ['a']),
        ];

        // Multi-key: priority desc, then owner asc (nulls last), then original insertion order on tie.
        $sorted = QuerySpec::create()
            ->orderBy('priority', SortDirection::Desc)
            ->orderBy('owner', SortDirection::Asc)
            ->apply($entities);
        self::assertSame([3, 2, 1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $sorted));

        // Nulls still sort last even in Desc order; two nulls tie and fall through to insertion order.
        $twoNulls = QuerySpec::create()->orderBy('owner', SortDirection::Desc)->apply($entities);
        self::assertSame([2, 3, 1, 4], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $twoNulls));

        // Boolean sorting and non-scalar fallback sorting stay deterministic.
        $byBool = QuerySpec::create()->orderBy('featured', SortDirection::Asc)->apply($entities);
        self::assertSame([2, 4, 1, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $byBool));

        $byTags = QuerySpec::create()->orderBy('tags', SortDirection::Asc)->apply($entities);
        self::assertSame([2, 4, 1, 3], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $byTags));

        // Mixed scalar types fallback cleanly.
        $mixed = [
            new RecordEntity(1, '10', 'n1', 'open', 1, '2026-01-01'),
            new RecordEntity(2, '2', 'n2', 'open', 2, '2026-01-01'),
        ];
        $mixedSorted = QuerySpec::create()->orderBy('code', SortDirection::Asc)->apply($mixed);
        self::assertSame([1, 2], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $mixedSorted));

        // Mixed type comparison between scalar and array triggers stringifyForSort on both branches.
        $mixedRowA = new class () implements EntityInterface {
            public function id(): int
            {
                return 1;
            }

            public function toArray(): array
            {
                return ['id' => 1, 'mix' => 10];
            }

            public static function fromArray(array $row): static
            {
                return new self();
            }
        };
        $mixedRowB = new class () implements EntityInterface {
            public function id(): int
            {
                return 2;
            }

            public function toArray(): array
            {
                return ['id' => 2, 'mix' => '2'];
            }

            public static function fromArray(array $row): static
            {
                return new self();
            }
        };
        $mixedRes = QuerySpec::create()->orderBy('mix', SortDirection::Asc)->apply([$mixedRowB, $mixedRowA]);
        self::assertSame([1, 2], [$mixedRes[0]->id(), $mixedRes[1]->id()]);
    }

    public function testImmutabilityMergeAndSlicing(): void
    {
        $entities = $this->sampleEntities();

        $base = QuerySpec::create()->whereNot('status', 'closed');
        $extra = QuerySpec::create()->orderBy('priority', SortDirection::Desc)->limit(2)->offset(1);
        $merged = $base->merge($extra);

        // Base spec untouched (Open/Closed principle):
        self::assertNull($base->getLimit());
        self::assertSame(0, $base->getOffset());
        self::assertCount(3, $base->apply($entities));

        // Merged spec combines predicates, sorts, and bounds:
        self::assertSame(2, $merged->getLimit());
        self::assertSame(1, $merged->getOffset());
        self::assertSame([2, 1], array_map(static fn (RecordEntity $e): int|string|null => $e->id(), $merged->apply($entities)));

        // Merging a spec without limit/offset preserves base limit/offset:
        $kept = $extra->merge(QuerySpec::create()->whereEq('status', 'open'));
        self::assertSame(2, $kept->getLimit());
        self::assertSame(1, $kept->getOffset());
    }

    public function testValidationThrowsFilteredQueryException(): void
    {
        try {
            QuerySpec::create()->whereEq('   ', 'x');
            self::fail('Expected FilteredQueryException for empty field.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('empty', $e->getMessage());
        }

        try {
            QuerySpec::create()->limit(-1);
            self::fail('Expected FilteredQueryException for negative limit.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('-1', $e->getMessage());
        }

        try {
            QuerySpec::create()->offset(-3);
            self::fail('Expected FilteredQueryException for negative offset.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('-3', $e->getMessage());
        }
    }
}
