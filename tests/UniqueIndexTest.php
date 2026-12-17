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
use Milpa\FilteredQueries\FilteredQueryException;
use Milpa\FilteredQueries\Tests\Fixtures\RecordEntity;
use Milpa\FilteredQueries\Tests\Fixtures\RecordStatus;
use Milpa\FilteredQueries\UniqueIndex;
use PHPUnit\Framework\TestCase;

final class UniqueIndexTest extends TestCase
{
    /** @return InMemoryRepository<RecordEntity> */
    private function seedRepository(): InMemoryRepository
    {
        /** @var InMemoryRepository<RecordEntity> $repo */
        $repo = new InMemoryRepository(RecordEntity::class);
        $repo->save(new RecordEntity(1, 'CODE-01', 'One', 'open', 1, '2026-01-01', 'alice', false, [], RecordStatus::Open));
        $repo->save(new RecordEntity(2, 'CODE-02', 'Two', 'active', 2, '2026-01-02', null, false, [], RecordStatus::Active));
        $repo->save(new RecordEntity(3, null, 'No Code', 'open', 3, '2026-01-03'));

        return $repo;
    }

    public function testOnFieldLookupNormalizationAndUniquenessAssertion(): void
    {
        $repo = $this->seedRepository();
        $index = UniqueIndex::onField($repo, 'code');

        self::assertSame('code-01', $index->normalize('  CODE-01  '));
        self::assertSame(1, $index->find('  code-01 ')?->id);
        self::assertNull($index->find('unknown'));
        self::assertNull($index->find('   '));

        self::assertTrue($index->exists('code-01'));
        self::assertFalse($index->exists('code-01', exceptId: 1));
        self::assertTrue($index->exists('code-01', exceptId: 2));
        self::assertFalse($index->exists('   '));

        $ok = $index->assertAvailable('CODE-03');
        self::assertTrue($ok->ok);
        self::assertSame('code-03', $ok->key);
        self::assertNull($ok->existing);
        self::assertNull($ok->error);
        self::assertSame(['ok' => true, 'code' => 'available', 'key' => 'code-03'], $ok->toResponse());

        $okSelf = $index->assertAvailable('code-01', exceptId: 1);
        self::assertTrue($okSelf->ok);

        $conflict = $index->assertAvailable('  code-01 ', message: 'Code already registered.');
        self::assertFalse($conflict->ok);
        self::assertSame(1, $conflict->existing?->id);
        self::assertSame('Code already registered.', $conflict->error);
        self::assertSame([
            'ok' => false,
            'code' => 'duplicate_key',
            'key' => 'code-01',
            'error' => 'Code already registered.',
            'existing_id' => 1,
        ], $conflict->toResponse());

        $defaultConflict = $index->assertAvailable('code-02');
        self::assertFalse($defaultConflict->ok);
        self::assertStringContainsString('code-02', (string) $defaultConflict->error);
    }

    public function testCaseSensitiveNoTrimAndEnumAndNonStringFields(): void
    {
        $repo = $this->seedRepository();

        $strict = UniqueIndex::onField($repo, 'code', caseInsensitive: false, trim: false);
        self::assertNull($strict->find('code-01'));
        self::assertSame(1, $strict->find('CODE-01')?->id);

        $byEnum = UniqueIndex::onField($repo, 'enum_status');
        self::assertSame(1, $byEnum->find('OPEN')?->id);

        $byTags = UniqueIndex::onField($repo, 'tags');
        self::assertNull($byTags->find('anything'));

        $byId = UniqueIndex::onField($repo, 'id');
        self::assertSame(2, $byId->find('2')?->id);
    }

    public function testMapAndStrictDuplicateDetection(): void
    {
        $repo = $this->seedRepository();
        $repo->save(new RecordEntity(4, '   ', 'Blank Code', 'open', 4, '2026-01-04'));

        $index = UniqueIndex::onField($repo, 'code');
        $map = $index->map();
        self::assertSame(['code-01', 'code-02'], array_keys($map));

        // Introduce a case-variant duplicate in storage:
        $repo->save(new RecordEntity(5, 'code-01', 'Duplicate', 'open', 5, '2026-01-05'));
        $nonStrict = $index->map(strict: false);
        self::assertSame(5, $nonStrict['code-01']->id);

        $this->expectException(FilteredQueryException::class);
        $index->map(strict: true);
    }

    public function testEmptyFieldAndEmptyKeyThrow(): void
    {
        $repo = $this->seedRepository();

        try {
            UniqueIndex::onField($repo, '  ');
            self::fail('Expected emptyField exception.');
        } catch (FilteredQueryException $e) {
            self::assertStringContainsString('empty', $e->getMessage());
        }

        $index = UniqueIndex::onField($repo, 'code');
        $this->expectException(FilteredQueryException::class);
        $index->assertAvailable('   ');
    }

    public function testUtf8CaseFoldingNormalizesAndMatchesAccentedKeys(): void
    {
        $repo = $this->seedRepository();
        $repo->save(new RecordEntity(10, 'ÁRBOL', 'Árbol Principal', 'open', 1, '2026-01-10'));

        $index = UniqueIndex::onField($repo, 'code');

        self::assertSame('árbol', $index->normalize('  ÁRBOL  '));
        self::assertSame(10, $index->find('árbol')?->id);
        self::assertTrue($index->exists('ÁrBoL'));
        self::assertFalse($index->assertAvailable('árbol')->ok);
    }
}
