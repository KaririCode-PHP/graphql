<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use Closure;
use KaririCode\GraphQL\Contract\CompositeType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;

// ── Type: ObjectType ─────────────────────────────────────────────────
// A composite type with fields, which may implement interfaces.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lists the fields a value of this type offers and the interfaces it
 * implements (as types or names). isTypeOf, when given, receives a value,
 * the context and the ResolveInfo and tells whether the value belongs to
 * this type: the executor asks it to resolve an interface or union
 * without resolveType, and checks every value completed as this type.
 *
 * Preconditions: field names are distinct (DuplicateMemberException otherwise);
 * the schema checks the rest when it is built.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none, if isTypeOf has none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $user = new ObjectType('User', [
 *     new FieldDefinition('id', new NonNullType('ID')),
 *     new FieldDefinition('name', 'String'),
 * ], interfaces: ['Node']);
 *
 * assert($user->field('name')?->type === 'String');
 * assert($user->implements('Node'));
 * ```
 *
 * References: GraphQL October 2021 §3.6 (objects) and §3.7 (interfaces).
 *
 * @api
 */
final readonly class ObjectType implements CompositeType
{
    /** @var array<string, FieldDefinition> */
    private array $index;

    /**
     * @param list<FieldDefinition> $fields
     * @param list<InterfaceType|string> $interfaces
     */
    public function __construct(
        public string $name,
        public array $fields,
        public array $interfaces = [],
        public ?Closure $isTypeOf = null,
        public string $description = '',
    ) {
        $this->index = Members::index($fields, $name);
    }

    public function field(string $name): ?FieldDefinition
    {
        return $this->index[$name] ?? null;
    }

    /** @return list<string> */
    public function interfaceNames(): array
    {
        return array_map(static fn(NamedType|string $interface): string => is_string($interface) ? $interface : $interface->name, $this->interfaces);
    }

    public function implements(string $interface): bool
    {
        return in_array(needle: $interface, haystack: $this->interfaceNames(), strict: true);
    }
}
