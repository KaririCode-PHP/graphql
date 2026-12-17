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
 * Preconditions: field names are distinct (SchemaException otherwise).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none, if resolveType has none.
 *
 * Example:
 *
 *     $node = new InterfaceType('Node', [new FieldDefinition('id', new NonNullType('ID'))]);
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
        $this->index = Members::index($fields, "interface {$name}");
    }

    public function field(string $name): ?FieldDefinition
    {
        return $this->index[$name] ?? null;
    }
}
