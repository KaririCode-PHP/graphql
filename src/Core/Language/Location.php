<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Exception\InvalidLocationException;

// ── Language: Location ───────────────────────────────────────────────
// A line and column in the source document, both from 1.
// ─────────────────────────────────────────────────────────────────────

/**
 * Points at the source of a field, when the parser records it, so an
 * error about that field can carry "locations" in the response.
 *
 * Preconditions: line and column are at least 1;
 * InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new Field('name', location: new Location(line: 3, column: 5));
 *
 * References: GraphQL October 2021 §7.1.2 (error result format,
 * locations).
 *
 * @api
 */
final readonly class Location
{
    public function __construct(
        public int $line,
        public int $column,
    ) {
        if ($line < 1 || $column < 1) {
            throw InvalidLocationException::belowOne(line: $line, column: $column);
        }
    }
}
