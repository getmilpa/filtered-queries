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

namespace Milpa\FilteredQueries\Tests\Fixtures;

use Milpa\Data\EntityInterface;

/**
 * Immutable test entity implementing {@see EntityInterface} across scalar, nullable, bool, and array fields.
 */
final readonly class RecordEntity implements EntityInterface
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int|string|null $id,
        public ?string $code,
        public string $name,
        public string $status,
        public int|float $priority,
        public string $createdAt,
        public ?string $owner = null,
        public bool $featured = false,
        public array $tags = [],
        public ?RecordStatus $enumStatus = null,
    ) {
    }

    public function id(): int|string|null
    {
        return $this->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $row = [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->status,
            'priority' => $this->priority,
            'created_at' => $this->createdAt,
            'owner' => $this->owner,
            'featured' => $this->featured,
            'tags' => $this->tags,
        ];

        if ($this->enumStatus !== null) {
            $row['enum_status'] = $this->enumStatus;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): static
    {
        $id = $row['id'] ?? null;
        $code = $row['code'] ?? null;
        $owner = $row['owner'] ?? null;
        $priority = $row['priority'] ?? 0;
        $tags = \is_array($row['tags'] ?? null) ? array_values(array_map(strval(...), $row['tags'])) : [];
        $enumRaw = $row['enum_status'] ?? null;
        $enumStatus = $enumRaw instanceof RecordStatus
            ? $enumRaw
            : (\is_string($enumRaw) ? RecordStatus::tryFrom($enumRaw) : null);

        return new self(
            id: \is_int($id) || \is_string($id) ? $id : null,
            code: \is_string($code) ? $code : null,
            name: \is_string($row['name'] ?? null) ? $row['name'] : '',
            status: \is_string($row['status'] ?? null) ? $row['status'] : 'open',
            priority: \is_int($priority) || \is_float($priority) ? $priority : 0,
            createdAt: \is_string($row['created_at'] ?? null) ? $row['created_at'] : '',
            owner: \is_string($owner) ? $owner : null,
            featured: (bool) ($row['featured'] ?? false),
            tags: $tags,
            enumStatus: $enumStatus,
        );
    }
}
