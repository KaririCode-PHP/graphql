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
 * ```php
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\Notation;
 * use KaririCode\GraphQL\Core\Validation\Context;
 * use KaririCode\GraphQL\Core\Validation\VariableUsage;
 *
 * $context = new Context();
 * $type = new NonNullType('ID');
 * $context->use(new VariableUsage('id', $type, hasLocationDefault: false, location: null));
 *
 * assert($context->usages()[0]->name === 'id');
 * assert(Notation::of($context->usages()[0]->type) === 'ID!');
 * ```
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
