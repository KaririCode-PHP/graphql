<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\ScalarTypeName;
use KaririCode\GraphQL\Exception\SchemaException;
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
 *     $types = (new TypeCollector())->collect([$query, null, null, $user]);
 *
 * References: GraphQL October 2021 §3.3 (schema: all types).
 *
 * @api
 */
final class TypeCollector
{
    /** @var array<string, NamedType> */
    private array $types = [];

    /** @var list<array{string, string}> names referenced, with where */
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

        foreach ($this->references as [$name, $where]) {
            if (!array_key_exists($name, $this->types)) {
                throw SchemaException::unknownType($name, $where);
            }
        }

        return $this->types;
    }

    private function add(NamedType $type): void
    {
        $known = $this->types[$type->name] ?? null;

        if ($known !== null) {
            if ($known !== $type) {
                throw SchemaException::duplicateType($type->name);
            }

            return;
        }

        $this->types[$type->name] = $type;

        if ($type instanceof ObjectType || $type instanceof InterfaceType) {
            $this->fields($type->name, $type->fields);
        }

        if ($type instanceof ObjectType) {
            $this->references(kind: 'interface', owner: $type->name, types: $type->interfaces);
        }

        if ($type instanceof UnionType) {
            $this->references(kind: 'member', owner: $type->name, types: $type->types);
        }

        if ($type instanceof InputObjectType) {
            $this->arguments("input {$type->name}", $type->fields);
        }
    }

    /** @param list<FieldDefinition> $fields */
    private function fields(string $owner, array $fields): void
    {
        foreach ($fields as $field) {
            $this->reference($field->type, "field {$owner}.{$field->name}");
            $this->arguments("field {$owner}.{$field->name}", $field->arguments);
        }
    }

    /** @param list<Argument> $arguments */
    private function arguments(string $owner, array $arguments): void
    {
        foreach ($arguments as $argument) {
            $this->reference($argument->type, "{$owner} ({$argument->name})");
        }
    }

    /** @param list<NamedType|string> $types */
    private function references(string $kind, string $owner, array $types): void
    {
        foreach ($types as $type) {
            $this->reference($type, "{$kind} of {$owner}");
        }
    }

    private function reference(Type|string $type, string $where): void
    {
        while ($type instanceof ListType || $type instanceof NonNullType) {
            $type = $type->ofType;
        }

        if (is_string($type)) {
            $this->references[] = [$type, $where];
        } elseif ($type instanceof NamedType) {
            $this->add($type);
        }
    }
}
