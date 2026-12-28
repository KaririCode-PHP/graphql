<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Definition;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Core\Type\NonNullType;

// ── Definition: Argument ─────────────────────────────────────────────
// An input value: an argument of a field or a field of an input object.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes one input value, which GraphQL uses for both the arguments
 * of a field and the fields of an input object: a name, an input type
 * (or the name of one) and an optional default. The default is an
 * internal value, used as given when the input leaves the value out.
 *
 * Preconditions: the type is an input type; the schema checks it when it
 * is built.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 *
 * $first = new Argument('first', 'Int', defaultValue: 10, description: 'Items per page.');
 * $id = new Argument('id', new NonNullType('ID'));
 *
 * assert($first->hasDefault() && !$first->isRequired());
 * assert($id->isRequired());
 * ```
 *
 * References: GraphQL October 2021 §3.6.1 (field arguments) and §3.10
 * (input objects).
 *
 * @api
 */
final readonly class Argument
{
    public function __construct(
        public string $name,
        public InputType|string $type,
        public mixed $defaultValue = Undefined::Value,
        public string $description = '',
    ) {}

    public function hasDefault(): bool
    {
        return $this->defaultValue !== Undefined::Value;
    }

    /** Required: the input must provide it, because it is non-null and has no default. */
    public function isRequired(): bool
    {
        return $this->type instanceof NonNullType && !$this->hasDefault();
    }
}
