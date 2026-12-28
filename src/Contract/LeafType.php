<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Exception\InvalidOutputValueException;

// ── Contract: LeafType ───────────────────────────────────────────────
// A scalar or enum: the end of every selection.
// ─────────────────────────────────────────────────────────────────────

/**
 * Converts between internal values and the values a response or a
 * request carries: serialize() for results, parseValue() for variables
 * and argument literals. serialize() throws an InvalidOutputValueException
 * and parseValue() an InvalidInputValueException, or any exception, for a
 * value the type cannot represent; the executor turns a failure into a
 * field or request error.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values; the conversions
 * are pure.
 *
 * Side effects: none expected; a custom scalar's closures should keep it
 * that way.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\LeafType;
 * use KaririCode\GraphQL\Enum\ScalarTypeName;
 *
 * $quantity = ScalarTypeName::Int->type();
 *
 * assert($quantity instanceof LeafType);
 * assert($quantity->serialize('42') === 42);    // a result converts without loss
 * assert($quantity->parseValue(3) === 3);       // an input must already be an integer
 * ```
 *
 * References: GraphQL October 2021 §3.5 (scalars) and §3.9 (enums).
 *
 * @api
 */
interface LeafType extends NamedType, InputType, OutputType
{
    /** @throws InvalidOutputValueException */
    public function serialize(mixed $value): mixed;

    /** @throws InvalidInputValueException */
    public function parseValue(mixed $value): mixed;
}
