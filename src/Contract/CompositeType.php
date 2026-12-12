<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: CompositeType ──────────────────────────────────────────
// An object, interface or union: a type that takes a selection set.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks the types a selection set selects from: objects, interfaces and
 * unions. A field of a composite type must have a selection set, and an
 * inline fragment may only condition on one.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $type instanceof CompositeType; // the field needs { ... }
 *
 * References: GraphQL October 2021 §5.3.3 (leaf field selections) and
 * §5.5.1.3 (fragments on composite types).
 *
 * @api
 */
interface CompositeType extends NamedType, OutputType {}
