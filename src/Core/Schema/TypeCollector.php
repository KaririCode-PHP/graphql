<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\ScalarTypeName;
use KaririCode\GraphQL\Exception\DuplicateTypeException;
use KaririCode\GraphQL\Exception\UnknownTypeException;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;

// ── Schema: TypeCollector ────────────────────────────────────────────
// Walks the types a schema reaches and builds its type map.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the name => type map of a schema: every named type given or
 * reachable through fields, arguments, interfaces, union members and
 * input fields, then the built-in scalars not already defined. Each
 * reference by name must end up in the map.
 *
 * Preconditions: called once per instance; one schema, one collector.
 *
 * Thread-safety: holds the map while collecting; not shared.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\TypeCollector;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $customer = new ObjectType('Customer', [new FieldDefinition('name', 'String')]);
 * $query = new ObjectType('Query', [new FieldDefinition('customer', $customer)]);
 *
 * $types = (new TypeCollector())->collect([$query, null, null]);
 *
 * assert($types['Customer'] === $customer);
 * assert(isset($types['Query'], $types['String'], $types['ID']));
 * ```
 *
 * References: GraphQL October 2021 §3.3 (schema: all types).
 *
 * @api
 */
final class TypeCollector
{
    /** @var array<string, NamedType> */
    private array $types = [];

    /** @var list<array{string, string}> names referenced, with the schema coordinate that references each */
    private array $references = [];

    /**
     * @param list<NamedType|null> $roots
     *
     * @return array<string, NamedType>
     */
    public function collect(array $roots): array
    {
        foreach ($roots as $type) {
            if ($type !== null) {
                $this->add($type);
            }
        }

        foreach (ScalarTypeName::cases() as $scalar) {
            $this->types[$scalar->name] ??= $scalar->type();
        }

        foreach ($this->references as [$name, $coordinate]) {
            if (!array_key_exists($name, $this->types)) {
                throw UnknownTypeException::referencedBy(typeName: $name, coordinate: $coordinate);
            }
        }

        return $this->types;
    }

    private function add(NamedType $type): void
    {
        $known = $this->types[$type->name] ?? null;

        if ($known !== null) {
            if ($known !== $type) {
                throw DuplicateTypeException::definedTwice($type->name);
            }

            return;
        }

        $this->types[$type->name] = $type;

        if ($type instanceof ObjectType || $type instanceof InterfaceType) {
            $this->fields($type->name, $type->fields);
        }

        if ($type instanceof ObjectType) {
            $this->references(owner: $type->name, types: $type->interfaces);
        }

        if ($type instanceof UnionType) {
            $this->references(owner: $type->name, types: $type->types);
        }

        if ($type instanceof InputObjectType) {
            foreach ($type->fields as $field) {
                $this->reference($field->type, "{$type->name}.{$field->name}");
            }
        }
    }

    /** @param list<FieldDefinition> $fields */
    private function fields(string $owner, array $fields): void
    {
        foreach ($fields as $field) {
            $this->reference($field->type, "{$owner}.{$field->name}");
            $this->arguments("{$owner}.{$field->name}", $field->arguments);
        }
    }

    /** @param list<Argument> $arguments */
    private function arguments(string $field, array $arguments): void
    {
        foreach ($arguments as $argument) {
            $this->reference($argument->type, "{$field}({$argument->name}:)");
        }
    }

    /**
     * The interfaces of an object type or the members of a union, which
     * have no coordinate of their own: the type that names them stands
     * for the reference.
     *
     * @param list<NamedType|string> $types
     */
    private function references(string $owner, array $types): void
    {
        foreach ($types as $type) {
            $this->reference($type, $owner);
        }
    }

    private function reference(Type|string $type, string $coordinate): void
    {
        while ($type instanceof ListType || $type instanceof NonNullType) {
            $type = $type->ofType;
        }

        if (is_string($type)) {
            $this->references[] = [$type, $coordinate];
        } elseif ($type instanceof NamedType) {
            $this->add($type);
        }
    }
}
