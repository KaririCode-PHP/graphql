<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Contract\CompositeType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;

// ── Schema: TypeComparator ───────────────────────────────────────────
// Equality, subtyping and overlap of types within one schema.
// ─────────────────────────────────────────────────────────────────────

/**
 * Answers the type questions validation asks: whether two types are the
 * same, whether a field type may stand where an interface expects
 * another (covariance), whether a variable may be used where an argument
 * of a given type goes, and whether two composite types share a possible
 * object type. Names are resolved through the schema.
 *
 * Preconditions: every name the types use is defined in the schema.
 *
 * Thread-safety: immutable; stateless beyond the schema.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Schema\TypeComparator;
 * use KaririCode\GraphQL\Core\Type\InterfaceType;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
 * $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: ['Node']);
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('node', $node)]), types: [$user]);
 * $types = new TypeComparator($schema);
 *
 * assert($types->isSubType(new NonNullType('User'), 'Node'));
 * assert(!$types->isSubType('Node', 'User'));
 * assert($types->isCompatible(new NonNullType('ID'), 'ID'));
 * ```
 *
 * References: GraphQL October 2021 §3.7 (IsValidImplementationFieldType),
 * §5.5.2.3 (fragment spread is possible) and §5.8.5 (AreTypesCompatible).
 *
 * @api
 */
final readonly class TypeComparator
{
    public function __construct(
        private Schema $schema,
    ) {}

    public function isEqual(Type|string $left, Type|string $right): bool
    {
        $left = $this->schema->resolve($left);
        $right = $this->schema->resolve($right);

        if ($left instanceof NonNullType && $right instanceof NonNullType) {
            return $this->isEqual($left->ofType, $right->ofType);
        }

        if ($left instanceof ListType && $right instanceof ListType) {
            return $this->isEqual($left->ofType, $right->ofType);
        }

        return $this->sameName($left, $right);
    }

    /** May a field of type `$sub` implement an interface field of type `$super`? */
    public function isSubType(Type|string $sub, Type|string $super): bool
    {
        $sub = $this->schema->resolve($sub);
        $super = $this->schema->resolve($super);

        if ($super instanceof NonNullType) {
            return $sub instanceof NonNullType && $this->isSubType($sub->ofType, $super->ofType);
        }

        if ($sub instanceof NonNullType) {
            return $this->isSubType($sub->ofType, $super);
        }

        if ($super instanceof ListType && $sub instanceof ListType) {
            return $this->isSubType($sub->ofType, $super->ofType);
        }

        return $this->isNamedSubType($sub, $super);
    }

    /** May a variable of type `$variable` be used where `$location` is expected? (non-null defaults handled by the caller) */
    public function isCompatible(Type|string $variable, Type|string $location): bool
    {
        $variable = $this->schema->resolve($variable);
        $location = $this->schema->resolve($location);

        if ($location instanceof NonNullType) {
            return $variable instanceof NonNullType && $this->isCompatible($variable->ofType, $location->ofType);
        }

        if ($variable instanceof NonNullType) {
            return $this->isCompatible($variable->ofType, $location);
        }

        if ($location instanceof ListType && $variable instanceof ListType) {
            return $this->isCompatible($variable->ofType, $location->ofType);
        }

        return $this->sameName($variable, $location);
    }

    /** Can a value be of both types: do they share a possible object type? */
    public function overlap(CompositeType $left, CompositeType $right): bool
    {
        $names = static fn(ObjectType $type): string => $type->name;

        return array_intersect(array_map($names, $this->schema->possibleTypes($left)), array_map($names, $this->schema->possibleTypes($right))) !== [];
    }

    /** The same named type, or an object type that belongs to the abstract type. */
    private function isNamedSubType(Type $sub, Type $super): bool
    {
        return $this->sameName($sub, $super)
            || ($super instanceof AbstractType && $sub instanceof ObjectType && $this->schema->isPossibleType($super, $sub));
    }

    private function sameName(Type $left, Type $right): bool
    {
        return $left instanceof NamedType && $right instanceof NamedType && $left->name === $right->name;
    }
}
