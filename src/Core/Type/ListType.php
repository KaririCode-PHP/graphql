<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Type;

// ── Type: ListType ───────────────────────────────────────────────────
// A wrapper: a list of the wrapped type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a type (or the name of one) as a list. A list field's resolver
 * returns any iterable; each item is completed as the wrapped type with
 * its index in the path. An input value that is not a list is coerced as
 * a list of one item.
 *
 * Preconditions: none; whether the list is an input or output type
 * follows the wrapped type, which the schema checks.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new ListType(new NonNullType('String')); // [String!]
 *
 * References: GraphQL October 2021 §3.11 (list).
 *
 * @api
 */
final readonly class ListType implements InputType, OutputType
{
    public function __construct(
        public Type|string $ofType,
    ) {}
}
