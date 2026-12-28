<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Contract\CompositeType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\UnknownTypeException;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;

// ── Schema: Schema ───────────────────────────────────────────────────
// The root types and every named type, checked when built.
// ─────────────────────────────────────────────────────────────────────

/**
 * Collects the named types reachable from the root types and from
 * `$types`, adds the built-in scalars it does not find, resolves every
 * reference by name and validates the result against the type system
 * rules (names, field and argument types, interfaces, unions, enums,
 * input objects). A schema that is built is valid: requests can only
 * fail on their own account. Types referenced only by name must be
 * listed in `$types`.
 *
 * Preconditions: each name belongs to one type instance; any rule broken
 * throws SchemaException.
 *
 * Thread-safety: immutable value; build it once and share it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ListType;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $customer = new ObjectType('Customer', [new FieldDefinition('name', 'String')]);
 * $schema = new Schema(
 *     query: new ObjectType('Query', [new FieldDefinition('customer', 'Customer')]),
 *     types: [$customer],   // referenced only by name, so it is listed here
 * );
 *
 * assert($schema->type('Customer') === $customer);
 * assert($schema->named(new NonNullType(new ListType('Customer'))) === $customer);
 * ```
 *
 * References: GraphQL October 2021 §3.3 (schema) and §3.6–§3.10 (type
 * validation); ADR-001.
 *
 * @api
 */
final readonly class Schema
{
    /** @var array<string, NamedType> */
    private array $typeMap;

    /** @var array<string, list<ObjectType>> interface name => the object types implementing it */
    private array $implementations;

    /** @param list<NamedType> $types */
    public function __construct(
        public ObjectType $query,
        public ?ObjectType $mutation = null,
        public ?ObjectType $subscription = null,
        array $types = [],
    ) {
        $this->typeMap = (new TypeCollector())->collect([$query, $mutation, $subscription, ...$types]);
        $this->implementations = self::implementations($this->typeMap);
        (new SchemaValidator($this))->validate();
    }

    public function type(string $name): ?NamedType
    {
        return $this->typeMap[$name] ?? null;
    }

    /** @return array<string, NamedType> */
    public function types(): array
    {
        return $this->typeMap;
    }

    public function rootType(OperationType $operation): ?ObjectType
    {
        return match ($operation) {
            OperationType::Query => $this->query,
            OperationType::Mutation => $this->mutation,
            OperationType::Subscription => $this->subscription,
        };
    }

    /** The type a reference stands for: a name is looked up; a type is returned as it is. */
    public function resolve(Type|string $type): Type
    {
        if (!is_string($type)) {
            return $type;
        }

        return $this->typeMap[$type] ?? throw UnknownTypeException::notInSchema($type);
    }

    /** The named type under any list and non-null wrappers. */
    public function named(Type|string $type): NamedType
    {
        $resolved = $this->resolve($type);

        while ($resolved instanceof ListType || $resolved instanceof NonNullType) {
            $resolved = $this->resolve($resolved->ofType);
        }

        return $resolved instanceof NamedType ? $resolved : throw UnknownTypeException::notInSchema(get_debug_type($resolved));
    }

    /** @return list<ObjectType> the object types a value of this type can have */
    public function possibleTypes(CompositeType $type): array
    {
        return match (true) {
            $type instanceof ObjectType => [$type],
            $type instanceof UnionType => $this->members($type),
            $type instanceof InterfaceType => $this->implementations[$type->name] ?? [],
            default => [],
        };
    }

    public function isPossibleType(AbstractType $abstract, ObjectType $object): bool
    {
        return match (true) {
            $abstract instanceof UnionType => $abstract->includes($object->name),
            $abstract instanceof InterfaceType => $object->implements($abstract->name),
            default => false,
        };
    }

    /** @return list<ObjectType> */
    private function members(UnionType $union): array
    {
        $members = [];

        foreach ($union->memberNames() as $name) {
            $member = $this->typeMap[$name] ?? null;

            if ($member instanceof ObjectType) {
                $members[] = $member;
            }
        }

        return $members;
    }

    /**
     * @param array<string, NamedType> $types
     *
     * @return array<string, list<ObjectType>>
     */
    private static function implementations(array $types): array
    {
        $implementations = [];

        foreach ($types as $type) {
            if ($type instanceof ObjectType) {
                foreach ($type->interfaceNames() as $interface) {
                    $implementations[$interface][] = $type;
                }
            }
        }

        return $implementations;
    }
}
