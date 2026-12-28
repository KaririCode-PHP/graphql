<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use Closure;
use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;

// ── Type: InterfaceType ──────────────────────────────────────────────
// An abstract type: fields every implementing object type offers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Declares fields that each object type implementing it must offer with
 * compatible types and arguments. A field of this type returns a value
 * of one of those object types; resolveType, or the objects' isTypeOf,
 * tells which. Interfaces implementing interfaces (GraphQL October 2021)
 * are not supported (ADR-007).
 *
 * Preconditions: field names are distinct (DuplicateMemberException otherwise).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none, if resolveType has none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\InterfaceType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $id = new FieldDefinition('id', 'ID');
 * $node = new InterfaceType('Node', [$id], resolveType: static fn () => 'User');
 * $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node)]), types: [$user]);
 * $query = new Operation(OperationType::Query, [new Field('node', selectionSet: [new Field('id')])]);
 *
 * $result = (new Executor($schema))->execute($query, rootValue: ['node' => ['id' => 7]]);
 *
 * assert($result->data === ['node' => ['id' => '7']]);
 * ```
 *
 * References: GraphQL October 2021 §3.7 (interfaces).
 *
 * @api
 */
final readonly class InterfaceType implements AbstractType
{
    /** @var array<string, FieldDefinition> */
    private array $index;

    /** @param list<FieldDefinition> $fields */
    public function __construct(
        public string $name,
        public array $fields,
        public ?Closure $resolveType = null,
        public string $description = '',
    ) {
        $this->index = Members::index($fields, $name);
    }

    public function field(string $name): ?FieldDefinition
    {
        return $this->index[$name] ?? null;
    }
}
