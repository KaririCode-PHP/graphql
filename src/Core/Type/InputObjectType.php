<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Core\Definition\Argument;

// ── Type: InputObjectType ────────────────────────────────────────────
// A structured input: named fields of input types.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes an input made of named fields, each an Argument (GraphQL
 * calls both input values). A field the input leaves out takes its
 * default, or is left out; a required field (non-null, no default) must
 * be present; a field the type does not define is an error.
 *
 * Preconditions: field names are distinct (SchemaException otherwise).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $filter = new InputObjectType('PostFilter', [
 *         new Argument('author', 'ID'),
 *         new Argument('first', 'Int', defaultValue: 10),
 *     ]);
 *
 * References: GraphQL October 2021 §3.10 (input objects).
 *
 * @api
 */
final readonly class InputObjectType implements NamedType, InputType
{
    /** @var array<string, Argument> */
    private array $index;

    /** @param list<Argument> $fields */
    public function __construct(
        public string $name,
        public array $fields,
        public string $description = '',
    ) {
        $this->index = Members::index($fields, "input {$name}");
    }

    public function field(string $name): ?Argument
    {
        return $this->index[$name] ?? null;
    }
}
