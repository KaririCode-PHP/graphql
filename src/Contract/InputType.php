<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: InputType ──────────────────────────────────────────────
// A type a variable, an argument or an input field may have.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks the types that may describe input: scalars, enums, input objects
 * and the wrappers. A wrapper is an input type only when what it wraps
 * is one; the schema checks that when it is built.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new Argument('filter', new InputObjectType('UserFilter', [new Argument('name', 'String')]));
 *
 * References: GraphQL October 2021 §3.4.2 (input and output types).
 *
 * @api
 */
interface InputType extends Type {}
