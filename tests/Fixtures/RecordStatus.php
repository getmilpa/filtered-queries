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

/**
 * Sample backed enum used to verify enum unwrapping in filters, grouping, and unique indexes.
 */
enum RecordStatus: string
{
    case Open = 'open';
    case Active = 'active';
    case Closed = 'closed';
}
