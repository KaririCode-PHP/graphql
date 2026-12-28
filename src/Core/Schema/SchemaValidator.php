<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Schema;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\NamedType;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Language\Name;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\UnionType;
use KaririCode\GraphQL\Core\Validation\Duplicates;
use KaririCode\GraphQL\Enum\SchemaElement;
use KaririCode\GraphQL\Exception\DuplicateMemberException;
use KaririCode\GraphQL\Exception\EmptyTypeException;
use KaririCode\GraphQL\Exception\InvalidImplementationException;
use KaririCode\GraphQL\Exception\InvalidInterfaceException;
use KaririCode\GraphQL\Exception\InvalidTypeSystemNameException;
use KaririCode\GraphQL\Exception\InvalidUnionMemberException;
use KaririCode\GraphQL\Exception\NotAnInputTypeException;
use KaririCode\GraphQL\Exception\NotAnOutputTypeException;
use KaririCode\GraphQL\Exception\ReservedTypeSystemNameException;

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
 * Side effects: none; throws a SchemaException at the first broken rule.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Schema\SchemaValidator;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 *
 * // the constructor of Schema already ran it, so a built schema passes again
 * (new SchemaValidator($schema))->validate();
 *
 * assert($schema->type('Query') !== null);
 * ```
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
            $this->name(element: self::element($type), name: $type->name);

            if ($type instanceof ObjectType) {
                $this->object($type);
            } elseif ($type instanceof InterfaceType) {
                $this->fields(element: SchemaElement::InterfaceType, owner: $type->name, fields: $type->fields);
            } elseif ($type instanceof UnionType) {
                $this->union($type);
            } elseif ($type instanceof EnumType) {
                $this->enum($type);
            } elseif ($type instanceof InputObjectType) {
                $this->input($type);
            }
        }
    }

    private function name(SchemaElement $element, string $name): void
    {
        if (!Name::isValid($name)) {
            throw InvalidTypeSystemNameException::notAName(element: $element, name: $name);
        }

        if (str_starts_with($name, '__')) {
            throw ReservedTypeSystemNameException::introspectionPrefix(element: $element, name: $name);
        }
    }

    /** The kind of a named type, as a failure names it. */
    private static function element(NamedType $type): SchemaElement
    {
        return match (true) {
            $type instanceof ObjectType => SchemaElement::ObjectType,
            $type instanceof InterfaceType => SchemaElement::InterfaceType,
            $type instanceof UnionType => SchemaElement::UnionType,
            $type instanceof EnumType => SchemaElement::EnumType,
            $type instanceof InputObjectType => SchemaElement::InputObjectType,
            default => SchemaElement::ScalarType,
        };
    }

    private function object(ObjectType $type): void
    {
        $this->fields(element: SchemaElement::ObjectType, owner: $type->name, fields: $type->fields);

        foreach (Duplicates::of($type->interfaceNames()) as $name) {
            throw DuplicateMemberException::of(element: SchemaElement::ImplementedInterface, owner: $type->name, name: $name);
        }

        foreach ($type->interfaceNames() as $name) {
            $interface = $this->schema->type($name);

            if (!$interface instanceof InterfaceType) {
                throw InvalidInterfaceException::notAnInterface(typeName: $type->name, interface: $name);
            }

            $this->implementation($type, $interface);
        }
    }

    /** @param list<FieldDefinition> $fields */
    private function fields(SchemaElement $element, string $owner, array $fields): void
    {
        if ($fields === []) {
            throw EmptyTypeException::of(element: $element, typeName: $owner);
        }

        foreach ($fields as $field) {
            $this->name(element: SchemaElement::Field, name: $field->name);
            $named = $this->schema->named($field->type);

            if (!$named instanceof OutputType) {
                throw NotAnOutputTypeException::at(coordinate: "{$owner}.{$field->name}", typeName: $named->name);
            }

            $this->arguments("{$owner}.{$field->name}", $field->arguments);
        }
    }

    /** @param list<Argument> $arguments */
    private function arguments(string $field, array $arguments): void
    {
        foreach ($arguments as $argument) {
            $this->name(element: SchemaElement::Argument, name: $argument->name);
        }

        foreach (Duplicates::of(array_map(static fn(Argument $argument): string => $argument->name, $arguments)) as $name) {
            throw DuplicateMemberException::of(element: SchemaElement::Argument, owner: $field, name: $name);
        }

        foreach ($arguments as $argument) {
            $this->inputType("{$field}({$argument->name}:)", $argument->type);
        }
    }

    private function inputType(string $coordinate, Type|string $type): void
    {
        $named = $this->schema->named($type);

        if (!$named instanceof InputType) {
            throw NotAnInputTypeException::at(coordinate: $coordinate, typeName: $named->name);
        }
    }

    private function union(UnionType $type): void
    {
        if ($type->types === []) {
            throw EmptyTypeException::of(element: SchemaElement::UnionType, typeName: $type->name);
        }

        foreach (Duplicates::of($type->memberNames()) as $member) {
            throw DuplicateMemberException::of(element: SchemaElement::UnionMember, owner: $type->name, name: $member);
        }

        foreach ($type->memberNames() as $member) {
            if (!$this->schema->type($member) instanceof ObjectType) {
                throw InvalidUnionMemberException::notAnObject(union: $type->name, member: $member);
            }
        }
    }

    private function enum(EnumType $type): void
    {
        if ($type->values === []) {
            throw EmptyTypeException::of(element: SchemaElement::EnumType, typeName: $type->name);
        }

        foreach (array_keys($type->values) as $key) {
            $name = (string) $key;
            $this->name(element: SchemaElement::EnumValue, name: $name);

            if (in_array(needle: $name, haystack: ['true', 'false', 'null'], strict: true)) {
                throw ReservedTypeSystemNameException::literalEnumValue($name);
            }
        }
    }

    private function input(InputObjectType $type): void
    {
        if ($type->fields === []) {
            throw EmptyTypeException::of(element: SchemaElement::InputObjectType, typeName: $type->name);
        }

        foreach ($type->fields as $field) {
            $this->name(element: SchemaElement::InputField, name: $field->name);
            $this->inputType("{$type->name}.{$field->name}", $field->type);
        }
    }

    private function implementation(ObjectType $object, InterfaceType $interface): void
    {
        foreach ($interface->fields as $expected) {
            $coordinate = "{$object->name}.{$expected->name}";
            $actual = $object->field($expected->name) ?? throw InvalidImplementationException::fieldMissing(coordinate: $coordinate, interface: $interface->name);

            if (!$this->types->isSubType($actual->type, $expected->type)) {
                throw InvalidImplementationException::fieldTypeMismatch(coordinate: $coordinate, interface: $interface->name, actual: Notation::of($actual->type), expected: Notation::of($expected->type));
            }

            $this->implementationArguments(object: $object->name, interface: $interface->name, expected: $expected, actual: $actual);
        }
    }

    private function implementationArguments(string $object, string $interface, FieldDefinition $expected, FieldDefinition $actual): void
    {
        foreach ($expected->arguments as $argument) {
            $coordinate = "{$object}.{$expected->name}({$argument->name}:)";
            $match = $actual->argument($argument->name) ?? throw InvalidImplementationException::argumentMissing(coordinate: $coordinate, interface: $interface);

            if (!$this->types->isEqual($match->type, $argument->type)) {
                throw InvalidImplementationException::argumentTypeMismatch(coordinate: $coordinate, interface: $interface, actual: Notation::of($match->type), expected: Notation::of($argument->type));
            }
        }

        foreach ($actual->arguments as $argument) {
            if ($argument->isRequired() && $expected->argument($argument->name) === null) {
                throw InvalidImplementationException::requiredArgumentAdded(coordinate: "{$object}.{$expected->name}({$argument->name}:)", interface: $interface);
            }
        }
    }
}
