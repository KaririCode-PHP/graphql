<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Error\ErrorList;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use Throwable;

// ── Execution: ValueCoercer ──────────────────────────────────────────
// Variables and arguments, coerced to the types the schema declares.
// ─────────────────────────────────────────────────────────────────────

/**
 * Coerces input. variables() applies CoerceVariableValues to what the
 * request provided (JSON-like values: a string for an enum, a map for an
 * input object, a single value for a list of one), with defaults and
 * required checks. arguments() applies CoerceArgumentValues to the
 * literals of a field, replacing each Variable by its coerced value: an
 * argument left out takes its default or stays absent; a required one
 * missing, or null where null is not allowed, fails the field. Unknown
 * input object fields fail; leaf values go through parseValue(). Each
 * refusal is an InvalidInputValueException built where the rule breaks; a
 * variable or argument wraps the refusal of its value as the previous
 * exception, and the client message reads as graphql-js words it.
 *
 * Preconditions: the operation passed validation, so every type named is
 * a known input type.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none, if the custom scalars' parsers have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ValueCoercer;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $definitions = [new Argument('first', 'Int', defaultValue: 10), new Argument('sku', 'ID')];
 *
 * $arguments = (new ValueCoercer($schema))->arguments($definitions, ['sku' => 7], variables: []);
 *
 * assert($arguments === ['first' => 10, 'sku' => '7']);
 * ```
 *
 * References: GraphQL October 2021 §6.1.2 (CoerceVariableValues), §6.4.1
 * (CoerceArgumentValues) and §3.10 (input coercion).
 *
 * @api
 */
final readonly class ValueCoercer
{
    public function __construct(
        private Schema $schema,
    ) {}

    /**
     * @param list<VariableDefinition> $definitions
     * @param array<string, mixed> $inputs
     */
    public function variables(array $definitions, array $inputs): VariableValues
    {
        $values = [];
        $errors = new ErrorList();

        foreach ($definitions as $definition) {
            try {
                /** @var mixed $value Psalm reports a mixed assignment without it; a coerced variable has any value (E-077). */
                $value = $this->variable($definition, $inputs);
            } catch (InvalidInputValueException $error) {
                $errors->add(GraphQLError::badInput($error->clientMessage()));

                continue;
            }

            if ($value !== Undefined::Value) {
                $values += [$definition->name => $value];
            }
        }

        return new VariableValues($values, $errors->all());
    }

    /**
     * @param list<Argument> $definitions
     * @param array<string, mixed> $nodes
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    public function arguments(array $definitions, array $nodes, array $variables): array
    {
        $coerced = [];

        foreach ($definitions as $argument) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a coerced argument has any value (E-077). */
            $value = array_key_exists($argument->name, $nodes) ? $this->argument(argument: $argument, node: $nodes[$argument->name], variables: $variables) : Undefined::Value;

            if ($value !== Undefined::Value) {
                $coerced += [$argument->name => $value];
            } elseif ($argument->hasDefault()) {
                $coerced += [$argument->name => $argument->defaultValue];
            } elseif ($argument->type instanceof NonNullType) {
                throw InvalidInputValueException::argumentNotProvided(argument: $argument->name, type: Notation::of($argument->type));
            }
        }

        return $coerced;
    }

    /**
     * A literal of the given type, with each Variable replaced by its
     * coerced value; Undefined::Value when the literal is a variable the
     * request did not provide.
     *
     * @param array<string, mixed> $variables
     */
    public function literal(mixed $node, Type|string $type, array $variables): mixed
    {
        if ($node instanceof Variable) {
            return array_key_exists($node->name, $variables) ? $variables[$node->name] : Undefined::Value;
        }

        $type = $this->schema->resolve($type);

        if ($type instanceof NonNullType) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a coerced literal has any value (E-077). */
            $value = $this->literal(node: $node, type: $type->ofType, variables: $variables);

            return $value === null ? throw InvalidInputValueException::nullForNonNull(value: $node, path: '', type: Notation::of($type)) : $value;
        }

        return match (true) {
            $node === null => null,
            $type instanceof ListType => $this->literalList(node: $node, itemType: $type->ofType, variables: $variables),
            $type instanceof InputObjectType => $this->literalObject(node: $node, type: $type, variables: $variables),
            $type instanceof EnumType => $node instanceof EnumLiteral ? self::leaf(type: $type, value: $node->name, node: $node) : throw InvalidInputValueException::notAnEnumLiteral(value: $node, type: $type->name),
            $type instanceof LeafType => $node instanceof EnumLiteral ? throw InvalidInputValueException::unexpectedEnumLiteral(value: $node, type: Notation::of($type)) : self::leaf(type: $type, value: $node, node: $node),
            default => throw InvalidInputValueException::notAnInputType(value: $node, path: '', type: Notation::of($type)),
        };
    }

    /** @param array<string, mixed> $inputs */
    private function variable(VariableDefinition $definition, array $inputs): mixed
    {
        $type = $this->schema->resolve($definition->type);

        if (!array_key_exists($definition->name, $inputs)) {
            if ($definition->hasDefault()) {
                return $this->literal(node: $definition->defaultValue, type: $type, variables: []);
            }

            return $type instanceof NonNullType
                ? throw InvalidInputValueException::variableNotProvided(variable: $definition->name, type: Notation::of($type))
                : Undefined::Value;
        }

        try {
            return $this->input(value: $inputs[$definition->name], type: $type, path: $definition->name);
        } catch (InvalidInputValueException $error) {
            throw InvalidInputValueException::variableInvalid(variable: $definition->name, previous: $error);
        }
    }

    private function input(mixed $value, Type $type, string $path): mixed
    {
        if ($type instanceof NonNullType) {
            return $value === null
                ? throw InvalidInputValueException::nullForNonNull(value: $value, path: $path, type: Notation::of($type))
                : $this->input(value: $value, type: $this->schema->resolve($type->ofType), path: $path);
        }

        return match (true) {
            $value === null => null,
            $type instanceof ListType => $this->inputList(value: $value, itemType: $this->schema->resolve($type->ofType), path: $path),
            $type instanceof InputObjectType => $this->inputObject(value: $value, type: $type, path: $path),
            $type instanceof LeafType => self::leafAt(type: $type, value: $value, path: $path),
            default => throw InvalidInputValueException::notAnInputType(value: $value, path: $path, type: Notation::of($type)),
        };
    }

    /** @return list<mixed> */
    private function inputList(mixed $value, Type $itemType, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return [$this->input(value: $value, type: $itemType, path: $path)];
        }

        $items = [];

        /** @var mixed $item Psalm reports a mixed assignment without it; a list in a variable holds any JSON values (E-077). */
        foreach ($value as $index => $item) {
            array_push($items, $this->input(value: $item, type: $itemType, path: "{$path}[{$index}]"));
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function inputObject(mixed $value, InputObjectType $type, string $path): array
    {
        if (!is_array($value)) {
            throw InvalidInputValueException::notAnObject(value: $value, path: $path, type: $type->name);
        }

        if ($value !== [] && array_is_list($value)) {
            throw InvalidInputValueException::notAnObject(value: $value, path: $path, type: $type->name);
        }

        foreach (array_keys($value) as $key) {
            if ($type->field((string) $key) === null) {
                throw InvalidInputValueException::undefinedField(value: $value, path: $path, field: (string) $key, type: $type->name);
            }
        }

        $coerced = [];

        foreach ($type->fields as $field) {
            if (array_key_exists($field->name, $value)) {
                $coerced += [$field->name => $this->input(value: $value[$field->name], type: $this->schema->resolve($field->type), path: "{$path}.{$field->name}")];
            } elseif ($field->hasDefault()) {
                $coerced += [$field->name => $field->defaultValue];
            } elseif ($field->type instanceof NonNullType) {
                throw InvalidInputValueException::fieldNotProvided(value: $value, path: $path, field: $field->name, type: Notation::of($field->type));
            }
        }

        return $coerced;
    }

    /** @param array<string, mixed> $variables */
    private function argument(Argument $argument, mixed $node, array $variables): mixed
    {
        try {
            /** @var mixed $value Psalm reports a mixed assignment without it; a coerced literal has any value (E-077). */
            $value = $this->literal(node: $node, type: $argument->type, variables: $variables);
        } catch (InvalidInputValueException $error) {
            throw InvalidInputValueException::argumentInvalid(argument: $argument->name, previous: $error);
        }

        if ($value === null && $argument->type instanceof NonNullType) {
            throw InvalidInputValueException::argumentNull(argument: $argument->name, type: Notation::of($argument->type));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return list<mixed>
     */
    private function literalList(mixed $node, Type|string $itemType, array $variables): array
    {
        $items = is_array($node) && array_is_list($node) ? $node : [$node];
        $values = [];

        /** @var mixed $item Psalm reports a mixed assignment without it; a list literal holds any literals (E-077). */
        foreach ($items as $item) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a coerced literal has any value (E-077). */
            $value = $this->literal(node: $item, type: $itemType, variables: $variables);
            array_push($values, $value === Undefined::Value ? null : $value);
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    private function literalObject(mixed $node, InputObjectType $type, array $variables): array
    {
        if (!is_array($node)) {
            throw InvalidInputValueException::notAnObject(value: $node, path: '', type: $type->name);
        }

        if ($node !== [] && array_is_list($node)) {
            throw InvalidInputValueException::notAnObject(value: $node, path: '', type: $type->name);
        }

        $coerced = [];

        foreach ($type->fields as $field) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a coerced input field has any value (E-077). */
            $value = $this->literalField(field: $field, node: $node, variables: $variables);

            if ($value !== Undefined::Value) {
                $coerced += [$field->name => $value];
            }
        }

        return $coerced;
    }

    /**
     * The value of one input object field written as a literal, its
     * default, or Undefined::Value when it is absent and optional.
     *
     * @param array<array-key, mixed> $node
     * @param array<string, mixed> $variables
     */
    private function literalField(Argument $field, array $node, array $variables): mixed
    {
        /** @var mixed $value Psalm reports a mixed assignment without it; a coerced input field has any value (E-077). */
        $value = array_key_exists($field->name, $node) ? $this->literal(node: $node[$field->name], type: $field->type, variables: $variables) : Undefined::Value;

        if ($value === Undefined::Value && $field->hasDefault()) {
            return $field->defaultValue;
        }

        if ($value === Undefined::Value && $field->type instanceof NonNullType) {
            throw InvalidInputValueException::fieldNotProvided(value: $node, path: '', field: $field->name, type: Notation::of($field->type));
        }

        if ($value === null && $field->type instanceof NonNullType) {
            throw InvalidInputValueException::fieldNull(value: $node, field: $field->name, type: Notation::of($field->type));
        }

        return $value;
    }

    private static function leaf(LeafType $type, mixed $value, mixed $node): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw InvalidInputValueException::notParsed(value: $node, path: '', type: Notation::of($type), previous: $error);
        }
    }

    private static function leafAt(LeafType $type, mixed $value, string $path): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw InvalidInputValueException::notParsed(value: $value, path: $path, type: Notation::of($type), previous: $error);
        }
    }
}
