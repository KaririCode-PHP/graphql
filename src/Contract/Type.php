<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: Type ───────────────────────────────────────────────────
// Any GraphQL type: a named type or a list or non-null wrapper.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks every value the type system accepts where a type is expected:
 * the named types (scalars, enums, objects, interfaces, unions, input
 * objects) and the ListType and NonNullType wrappers. Where a type may be
 * referenced before it is defined, a string with its name stands for it
 * and the schema resolves it.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $type = new NonNullType(new ListType('User')); // [User]!
 *
 * References: GraphQL October 2021 §3 (type system) and §3.11 (wrapping
 * types).
 *
 * @api
 */
interface Type {}
