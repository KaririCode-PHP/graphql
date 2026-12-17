<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Language\Location;

// ── Validation: VariableUsage ────────────────────────────────────────
// A place where an operation uses a variable, and the type it expects.
// ─────────────────────────────────────────────────────────────────────

/**
 * Records one use of a variable: its name, the type of the position
 * (argument, input field, list item, directive argument), whether that
 * position has a default of its own, and the location of the field.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new VariableUsage(name: 'id', type: new NonNullType('ID'), hasLocationDefault: false, location: null);
 *
 * References: GraphQL October 2021 §5.8.5 (all variable usages are
 * allowed).
 *
 * @api
 */
final readonly class VariableUsage
{
    public function __construct(
        public string $name,
        public Type $type,
        public bool $hasLocationDefault,
        public ?Location $location,
    ) {}
}
