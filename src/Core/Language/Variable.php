<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;

// ── Language: Variable ───────────────────────────────────────────────
// A reference to a variable inside an argument value: $name.
// ─────────────────────────────────────────────────────────────────────

/**
 * Stands for the value of an operation variable wherever an argument
 * value or a part of one goes. The operation must define the variable,
 * with a type its position accepts; validation checks both.
 *
 * Preconditions: the name follows the GraphQL name syntax, without "$";
 * InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new Field('user', arguments: ['id' => new Variable('id')], selectionSet: [new Field('name')]);
 *
 * References: GraphQL October 2021 §2.10 (variables).
 *
 * @api
 */
final readonly class Variable
{
    public function __construct(
        public string $name,
    ) {
        Name::check(DocumentElement::Variable, $name);
    }
}
