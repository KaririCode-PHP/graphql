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
 * Preconditions: field names are distinct (DuplicateMemberException otherwise).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ValueCoercer;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\InputObjectType;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $filter = new InputObjectType('OrderFilter', [
 *     new Argument('customer', new NonNullType('ID')),
 *     new Argument('first', 'Int', defaultValue: 10),
 * ]);
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('orders', 'String', [new Argument('filter', $filter)]),
 * ]));
 *
 * $arguments = (new ValueCoercer($schema))->arguments(
 *     $schema->query->field('orders')->arguments,
 *     ['filter' => ['customer' => 7]],
 *     variables: [],
 * );
 *
 * assert($arguments === ['filter' => ['customer' => '7', 'first' => 10]]);
 * ```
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
        $this->index = Members::index($fields, $name);
    }

    public function field(string $name): ?Argument
    {
        return $this->index[$name] ?? null;
    }
}
