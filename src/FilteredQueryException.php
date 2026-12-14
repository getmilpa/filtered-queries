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

/**
 * Thrown when a query specification, pagination bound, or unique-index configuration is invalid.
 */
final class FilteredQueryException extends \InvalidArgumentException
{
    /**
     * Raised when a field name passed to a filter, sort, group, or index clause is empty.
     */
    public static function emptyField(): self
    {
        return new self('Field name cannot be empty.');
    }

    /**
     * Raised when a query or page limit is negative.
     */
    public static function negativeLimit(int $limit): self
    {
        return new self(\sprintf('Limit must be greater than or equal to 0; got %d.', $limit));
    }

    /**
     * Raised when a query or page offset is negative.
     */
    public static function negativeOffset(int $offset): self
    {
        return new self(\sprintf('Offset must be greater than or equal to 0; got %d.', $offset));
    }

    /**
     * Raised when a natural key passed to {@see UniqueIndex::assertAvailable()} normalizes to empty.
     */
    public static function emptyKey(): self
    {
        return new self('Natural key cannot be empty.');
    }

    /**
     * Raised by {@see UniqueIndex::map()} in strict mode when storage holds duplicate normalized keys.
     */
    public static function duplicateKey(string $key): self
    {
        return new self(\sprintf('Duplicate natural key "%s" found in repository.', $key));
    }
}
