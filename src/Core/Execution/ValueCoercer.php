<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Error\ErrorList;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use Throwable;

use function array_key_exists;
use function is_array;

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
        return (new LiteralCoercer($this->schema))->arguments(definitions: $definitions, nodes: $nodes, variables: $variables);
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
        return (new LiteralCoercer($this->schema))->literal(node: $node, type: $type, variables: $variables);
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

    private static function leafAt(LeafType $type, mixed $value, string $path): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw InvalidInputValueException::notParsed(value: $value, path: $path, type: Notation::of($type), previous: $error);
        }
    }
}
