<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidOperationException ─────────────────────────────
// A parser built an operation GraphQL syntax cannot express.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects an operation model that no GraphQL document can produce: a
 * name outside the GraphQL name syntax, an empty selection set, a source
 * location before line 1 or column 1. A parser that follows the grammar
 * never triggers it; it guards the executor against a parser that does
 * not.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw InvalidOperationException::invalidName('field', '1st');
 *
 * References: GraphQL October 2021 §2.1.9 (names) and §2.4 (selection
 * sets); ADR-001; ADR-004.
 *
 * @api
 */
final class InvalidOperationException extends ValidationException implements GraphQLException
{
    public static function invalidName(string $kind, string $name): self
    {
        return new self(GqlCode::InvalidDocumentName, ucfirst($kind) . ' name ' . self::quote($name) . ' is not a GraphQL name: a letter or "_" followed by letters, digits or "_".');
    }

    public static function emptySelectionSet(string $where): self
    {
        return new self(GqlCode::EmptySelectionSet, "The selection set of {$where} is empty; GraphQL requires at least one selection.");
    }

    public static function invalidLocation(int $line, int $column): self
    {
        return new self(GqlCode::InvalidLocation, "Source location {$line}:{$column} is invalid; lines and columns start at 1.");
    }
}
