<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Enum\DocumentElement;

// ── Language: VariableDefinition ─────────────────────────────────────
// $name: Type = default, declared by an operation.
// ─────────────────────────────────────────────────────────────────────

/**
 * Declares a variable of an operation: its name, its input type (a type
 * or the name of one, wrapped as the document writes it) and an optional
 * default literal. The executor coerces the provided value, or the
 * default, before anything runs; a variable that cannot be coerced fails
 * the whole request.
 *
 * Preconditions: the name follows the GraphQL name syntax, without "$";
 * InvalidOperationException otherwise. The default contains no Variable.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\VariableDefinition;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 *
 * $first = new VariableDefinition('first', 'Int', defaultValue: 10);
 * $id = new VariableDefinition('id', new NonNullType('ID'));
 *
 * assert($first->hasDefault() && !$id->hasDefault());
 * ```
 *
 * References: GraphQL October 2021 §2.10 (variables) and §6.1.2
 * (CoerceVariableValues).
 *
 * @api
 */
final readonly class VariableDefinition
{
    public function __construct(
        public string $name,
        public InputType|string $type,
        public mixed $defaultValue = Undefined::Value,
    ) {
        Name::check(DocumentElement::Variable, $name);
    }

    public function hasDefault(): bool
    {
        return $this->defaultValue !== Undefined::Value;
    }
}
