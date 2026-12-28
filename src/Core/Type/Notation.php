<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\Type;

// ── Type: Notation ───────────────────────────────────────────────────
// Writes a type the way a document does: [User!]!.
// ─────────────────────────────────────────────────────────────────────

/**
 * Prints a type in GraphQL notation for error messages: the name of a
 * named type (or the name a string reference holds), brackets for a list
 * and "!" for non-null.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Type\ListType;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\Notation;
 *
 * assert(Notation::of(new NonNullType(new ListType('User'))) === '[User]!');
 * ```
 *
 * References: GraphQL October 2021 §2.11 (type references).
 *
 * @api
 */
final class Notation
{
    public static function of(Type|string $type): string
    {
        return match (true) {
            is_string($type) => $type,
            $type instanceof NonNullType => self::of($type->ofType) . '!',
            $type instanceof ListType => '[' . self::of($type->ofType) . ']',
            $type instanceof NamedType => $type->name,
            default => get_debug_type($type),
        };
    }
}
