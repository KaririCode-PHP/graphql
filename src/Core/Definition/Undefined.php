<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Definition;

// ── Definition: Undefined ────────────────────────────────────────────
// The absence of a value, distinct from null.
// ─────────────────────────────────────────────────────────────────────

/**
 * Stands for "no value" where null is a value of its own: the default of
 * an argument, an input field or a variable definition that declares
 * none. GraphQL tells the two apart, since an argument whose default is
 * null receives null, and one without a default is left out.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum case; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\Undefined;
 *
 * $limit = new Argument('limit', 'Int');
 * $offset = new Argument('offset', 'Int', defaultValue: null);
 *
 * assert($limit->defaultValue === Undefined::Value);   // no default at all
 * assert($offset->hasDefault() && $offset->defaultValue === null);
 * ```
 *
 * References: GraphQL October 2021 §6.4.1 (CoerceArgumentValues) and
 * §6.1.2 (CoerceVariableValues).
 *
 * @api
 */
enum Undefined
{
    case Value;
}
