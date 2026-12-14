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
 * Sort direction for deterministic {@see QuerySpec::orderBy()} and {@see EntityQuery::orderBy()} clauses.
 */
enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
