<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

// ── Execution: Bubble ────────────────────────────────────────────────
// A null that must travel up to the nearest nullable field.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks a position whose non-null value failed: the error is already in
 * the response, and the null propagates to the parent. A nullable field
 * or list item turns it into null; a non-null one passes it on; at the
 * root it makes "data" null.
 *
 * @internal
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum case; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $value === Bubble::Null; // a non-null descendant failed
 *
 * References: GraphQL October 2021 §6.4.4 (handling field errors).
 */
enum Bubble
{
    case Null;
}
