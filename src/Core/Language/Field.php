<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Exception\EmptySelectionSetException;

// ── Language: Field ──────────────────────────────────────────────────
// A field selection: name, alias, arguments, sub-selections.
// ─────────────────────────────────────────────────────────────────────

/**
 * Selects one field. Argument values are literals: null, booleans,
 * integers, floats, strings, lists, maps (name => value) for input
 * objects, EnumLiteral for enum values and Variable for a reference to a
 * variable, at any depth. A field of a composite type has a non-empty
 * selection set; a leaf field has none (null). The response key is the
 * alias when there is one.
 *
 * Preconditions: the name, the alias and the argument names follow the
 * GraphQL name syntax, and the selection set is null or not empty;
 * InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Variable;
 *
 * $field = new Field(
 *     'customer',
 *     arguments: ['id' => new Variable('id')],
 *     selectionSet: [new Field('name')],
 *     alias: 'buyer',
 * );
 *
 * assert($field->responseKey() === 'buyer');
 * ```
 *
 * References: GraphQL October 2021 §2.5 (fields), §2.6 (arguments), §2.7
 * (aliases) and §2.9 (input values).
 *
 * @api
 */
final readonly class Field implements Selection
{
    /**
     * @param array<string, mixed> $arguments
     * @param list<Selection>|null $selectionSet
     * @param list<Directive> $directives
     */
    public function __construct(
        public string $name,
        public array $arguments = [],
        public ?array $selectionSet = null,
        public ?string $alias = null,
        public array $directives = [],
        public ?Location $location = null,
    ) {
        Name::check(DocumentElement::Field, $name);

        if ($alias !== null) {
            Name::check(DocumentElement::Alias, $alias);
        }

        foreach (array_keys($arguments) as $argument) {
            Name::check(DocumentElement::Argument, $argument);
        }

        if ($selectionSet === []) {
            throw EmptySelectionSetException::ofField($name);
        }
    }

    public function responseKey(): string
    {
        return $this->alias ?? $this->name;
    }
}
