<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Core\Language\Name;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use KaririCode\GraphQL\Core\Validation\Duplicates;

// ── Schema: SchemaValidator ──────────────────────────────────────────
// The type system rules, checked once when a schema is built.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks every named type of a schema: names follow the syntax and do
 * not start with "__"; objects, interfaces and input objects have
 * fields, enums values and unions members; fields return output types
 * and arguments and input fields take input types; argument names are
 * distinct; unions include object types only; each object implements
 * its interfaces as §3.7 requires (every field, with a covariant type,
 * every argument with an equal type, no extra required argument).
 *
 * Preconditions: the type map is complete (TypeCollector ran).
 *
 * Thread-safety: immutable; runs once per schema.
 *
 * Side effects: none; throws SchemaException at the first broken rule.
 *
 * Example:
 *
 *     (new SchemaValidator($schema))->validate();
 *
 * References: GraphQL October 2021 §3.6.2, §3.7.2, §3.8.1, §3.9.1 and
 * §3.10.1 (type validation).
 *
 * @api
 */
final readonly class SchemaValidator
{
    private TypeComparator $types;

    public function __construct(
        private Schema $schema,
    ) {
        $this->types = new TypeComparator($schema);
    }

    public function validate(): void
    {
        foreach ($this->schema->types() as $type) {
            $this->name('type', $type->name);

            if ($type instanceof ObjectType) {
                $this->object($type);
            } elseif ($type instanceof InterfaceType) {
                $this->fields(kind: 'interface', owner: $type->name, fields: $type->fields);
            } elseif ($type instanceof UnionType) {
                $this->union($type);
            } elseif ($type instanceof EnumType) {
                $this->enum($type);
            } elseif ($type instanceof InputObjectType) {
                $this->input($type);
            }
        }
    }

    private function name(string $kind, string $name): void
    {
        if (!Name::isValid($name)) {
            throw SchemaException::invalidName($kind, $name);
        }

        if (str_starts_with($name, '__')) {
            throw SchemaException::reservedName($kind, $name);
        }
    }

    private function object(ObjectType $type): void
    {
        $this->fields(kind: 'type', owner: $type->name, fields: $type->fields);

        foreach (Duplicates::of($type->interfaceNames()) as $name) {
            throw SchemaException::duplicateMember(kind: 'interface', owner: "type {$type->name}", name: $name);
        }

        foreach ($type->interfaceNames() as $name) {
            $interface = $this->schema->type($name);

            if (!$interface instanceof InterfaceType) {
                throw SchemaException::invalidInterface($type->name, $name);
            }

            $this->implementation($type, $interface);
        }
    }

    /** @param list<FieldDefinition> $fields */
    private function fields(string $kind, string $owner, array $fields): void
    {
        if ($fields === []) {
            throw SchemaException::emptyType($kind, $owner);
        }

        foreach ($fields as $field) {
            $this->name('field', $field->name);
            $named = $this->schema->named($field->type);

            if (!$named instanceof OutputType) {
                throw SchemaException::notAnOutputType("field {$owner}.{$field->name}", $named->name);
            }

            $this->arguments("{$owner}.{$field->name}", $field->arguments);
        }
    }

    /** @param list<Argument> $arguments */
    private function arguments(string $field, array $arguments): void
    {
        foreach ($arguments as $argument) {
            $this->name('argument', $argument->name);
        }

        foreach (Duplicates::of(array_map(static fn(Argument $argument): string => $argument->name, $arguments)) as $name) {
            throw SchemaException::duplicateMember(kind: 'argument', owner: "field {$field}", name: $name);
        }

        foreach ($arguments as $argument) {
            $this->inputType("argument {$field}({$argument->name}:)", $argument->type);
        }
    }

    private function inputType(string $where, Type|string $type): void
    {
        $named = $this->schema->named($type);

        if (!$named instanceof InputType) {
            throw SchemaException::notAnInputType($where, $named->name);
        }
    }

    private function union(UnionType $type): void
    {
        if ($type->types === []) {
            throw SchemaException::emptyType('union', $type->name);
        }

        foreach (Duplicates::of($type->memberNames()) as $member) {
            throw SchemaException::duplicateMember(kind: 'member', owner: "union {$type->name}", name: $member);
        }

        foreach ($type->memberNames() as $member) {
            if (!$this->schema->type($member) instanceof ObjectType) {
                throw SchemaException::invalidUnionMember($type->name, $member);
            }
        }
    }

    private function enum(EnumType $type): void
    {
        if ($type->values === []) {
            throw SchemaException::emptyType('enum', $type->name);
        }

        foreach (array_keys($type->values) as $key) {
            $name = (string) $key;
            $this->name('enum value', $name);

            if (in_array(needle: $name, haystack: ['true', 'false', 'null'], strict: true)) {
                throw SchemaException::reservedName('enum value', $name);
            }
        }
    }

    private function input(InputObjectType $type): void
    {
        if ($type->fields === []) {
            throw SchemaException::emptyType('input', $type->name);
        }

        foreach ($type->fields as $field) {
            $this->name('input field', $field->name);
            $this->inputType("input field {$type->name}.{$field->name}", $field->type);
        }
    }

    private function implementation(ObjectType $object, InterfaceType $interface): void
    {
        foreach ($interface->fields as $expected) {
            $actual = $object->field($expected->name) ?? throw SchemaException::invalidImplementation(type: $object->name, interface: $interface->name, reason: "field {$expected->name} is missing");

            if (!$this->types->isSubType($actual->type, $expected->type)) {
                throw SchemaException::invalidImplementation(type: $object->name, interface: $interface->name, reason: "field {$expected->name} returns " . Notation::of($actual->type) . ', not ' . Notation::of($expected->type) . ' or a subtype of it');
            }

            $this->implementationArguments(object: $object->name, interface: $interface->name, expected: $expected, actual: $actual);
        }
    }

    private function implementationArguments(string $object, string $interface, FieldDefinition $expected, FieldDefinition $actual): void
    {
        foreach ($expected->arguments as $argument) {
            $match = $actual->argument($argument->name);

            if ($match === null || !$this->types->isEqual($match->type, $argument->type)) {
                throw SchemaException::invalidImplementation(type: $object, interface: $interface, reason: "field {$expected->name} must take argument {$argument->name}: " . Notation::of($argument->type));
            }
        }

        foreach ($actual->arguments as $argument) {
            if ($argument->isRequired() && $expected->argument($argument->name) === null) {
                throw SchemaException::invalidImplementation(type: $object, interface: $interface, reason: "field {$expected->name} adds the required argument {$argument->name}");
            }
        }
    }
}
