<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\ClientSafe;
use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Error\ValuePrinter;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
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
 * input object fields fail; leaf values go through parseValue().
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
 *     $arguments = $coercer->arguments($definition->arguments, $field->arguments, $variables); // ['first' => 10]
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
        $errors = [];

        foreach ($definitions as $definition) {
            try {
                /** @var mixed $value */
                $value = $this->variable($definition, $inputs);
            } catch (CoercionException $error) {
                $errors[] = GraphQLError::badInput($error->clientMessage());

                continue;
            }

            if ($value !== Undefined::Value) {
                $values += [$definition->name => $value];
            }
        }

        return new VariableValues($values, $errors);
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
            /** @var mixed $value */
            $value = array_key_exists($argument->name, $nodes) ? $this->argument(argument: $argument, node: $nodes[$argument->name], variables: $variables) : Undefined::Value;

            if ($value !== Undefined::Value) {
                $coerced += [$argument->name => $value];
            } elseif ($argument->hasDefault()) {
                $coerced += [$argument->name => $argument->defaultValue];
            } elseif ($argument->type instanceof NonNullType) {
                throw CoercionException::invalidInput("Argument \"{$argument->name}\" of required type \"" . Notation::of($argument->type) . '" was not provided.');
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
            /** @var mixed $value */
            $value = $this->literal(node: $node, type: $type->ofType, variables: $variables);

            return $value === null ? throw self::invalid($node, 'Expected non-nullable type "' . Notation::of($type) . '" not to be null.') : $value;
        }

        return match (true) {
            $node === null => null,
            $type instanceof ListType => $this->literalList(node: $node, itemType: $type->ofType, variables: $variables),
            $type instanceof InputObjectType => $this->literalObject(node: $node, type: $type, variables: $variables),
            $type instanceof EnumType => $node instanceof EnumLiteral ? self::leaf(type: $type, value: $node->name, node: $node) : throw self::invalid($node, "Enum \"{$type->name}\" cannot represent non-enum value."),
            $type instanceof LeafType => $node instanceof EnumLiteral ? throw self::invalid($node, "Expected type \"{$type->name}\".") : self::leaf(type: $type, value: $node, node: $node),
            default => throw self::invalid($node, 'Expected an input type, found ' . Notation::of($type) . '.'),
        };
    }

    /** @param array<string, mixed> $inputs */
    private function variable(VariableDefinition $definition, array $inputs): mixed
    {
        $type = $this->schema->resolve($definition->type);
        $name = '$' . $definition->name;

        if (!array_key_exists($definition->name, $inputs)) {
            if ($definition->hasDefault()) {
                return $this->literal(node: $definition->defaultValue, type: $type, variables: []);
            }

            return $type instanceof NonNullType
                ? throw CoercionException::invalidInput("Variable \"{$name}\" of required type \"" . Notation::of($type) . '" was not provided.')
                : Undefined::Value;
        }

        try {
            return $this->input(value: $inputs[$definition->name], type: $type, path: $definition->name);
        } catch (CoercionException $error) {
            throw CoercionException::invalidInput("Variable \"{$name}\" got invalid value " . $error->clientMessage());
        }
    }

    private function input(mixed $value, Type $type, string $path): mixed
    {
        if ($type instanceof NonNullType) {
            return $value === null
                ? throw self::invalidAt(value: $value, path: $path, reason: 'Expected non-nullable type "' . Notation::of($type) . '" not to be null.')
                : $this->input(value: $value, type: $this->schema->resolve($type->ofType), path: $path);
        }

        return match (true) {
            $value === null => null,
            $type instanceof ListType => $this->inputList(value: $value, itemType: $this->schema->resolve($type->ofType), path: $path),
            $type instanceof InputObjectType => $this->inputObject(value: $value, type: $type, path: $path),
            $type instanceof LeafType => self::leafAt(type: $type, value: $value, path: $path),
            default => throw self::invalidAt(value: $value, path: $path, reason: 'Expected an input type, found ' . Notation::of($type) . '.'),
        };
    }

    /** @return list<mixed> */
    private function inputList(mixed $value, Type $itemType, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return [$this->input(value: $value, type: $itemType, path: $path)];
        }

        $items = [];

        /** @var mixed $item */
        foreach ($value as $index => $item) {
            array_push($items, $this->input(value: $item, type: $itemType, path: "{$path}[{$index}]"));
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function inputObject(mixed $value, InputObjectType $type, string $path): array
    {
        if (!is_array($value)) {
            throw self::invalidAt(value: $value, path: $path, reason: "Expected type \"{$type->name}\" to be an object.");
        }

        if ($value !== [] && array_is_list($value)) {
            throw self::invalidAt(value: $value, path: $path, reason: "Expected type \"{$type->name}\" to be an object.");
        }

        foreach (array_keys($value) as $key) {
            if ($type->field((string) $key) === null) {
                throw self::invalidAt(value: $value, path: $path, reason: "Field \"{$key}\" is not defined by type \"{$type->name}\".");
            }
        }

        $coerced = [];

        foreach ($type->fields as $field) {
            if (array_key_exists($field->name, $value)) {
                $coerced += [$field->name => $this->input(value: $value[$field->name], type: $this->schema->resolve($field->type), path: "{$path}.{$field->name}")];
            } elseif ($field->hasDefault()) {
                $coerced += [$field->name => $field->defaultValue];
            } elseif ($field->type instanceof NonNullType) {
                throw self::invalidAt(value: $value, path: $path, reason: "Field \"{$field->name}\" of required type \"" . Notation::of($field->type) . '" was not provided.');
            }
        }

        return $coerced;
    }

    /** @param array<string, mixed> $variables */
    private function argument(Argument $argument, mixed $node, array $variables): mixed
    {
        try {
            /** @var mixed $value */
            $value = $this->literal(node: $node, type: $argument->type, variables: $variables);
        } catch (CoercionException $error) {
            throw CoercionException::invalidInput("Argument \"{$argument->name}\" has invalid value " . $error->clientMessage());
        }

        if ($value === null && $argument->type instanceof NonNullType) {
            throw CoercionException::invalidInput("Argument \"{$argument->name}\" of non-null type \"" . Notation::of($argument->type) . '" must not be null.');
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

        /** @var mixed $item */
        foreach ($items as $item) {
            /** @var mixed $value */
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
            throw self::invalid($node, "Expected type \"{$type->name}\" to be an object.");
        }

        if ($node !== [] && array_is_list($node)) {
            throw self::invalid($node, "Expected type \"{$type->name}\" to be an object.");
        }

        $coerced = [];

        foreach ($type->fields as $field) {
            /** @var mixed $value */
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
        /** @var mixed $value */
        $value = array_key_exists($field->name, $node) ? $this->literal(node: $node[$field->name], type: $field->type, variables: $variables) : Undefined::Value;

        if ($value === Undefined::Value && $field->hasDefault()) {
            return $field->defaultValue;
        }

        if ($value === Undefined::Value && $field->type instanceof NonNullType) {
            throw self::invalid($node, "Field \"{$field->name}\" of required type \"" . Notation::of($field->type) . '" was not provided.');
        }

        if ($value === null && $field->type instanceof NonNullType) {
            throw self::invalid($node, "Field \"{$field->name}\" of non-null type \"" . Notation::of($field->type) . '" must not be null.');
        }

        return $value;
    }

    private static function leaf(LeafType $type, mixed $value, mixed $node): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw self::invalid($node, $error instanceof ClientSafe ? $error->clientMessage() : "Expected type \"{$type->name}\".");
        }
    }

    private static function leafAt(LeafType $type, mixed $value, string $path): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw self::invalidAt(value: $value, path: $path, reason: $error instanceof ClientSafe ? $error->clientMessage() : "Expected type \"{$type->name}\".");
        }
    }

    private static function invalid(mixed $value, string $reason): CoercionException
    {
        return CoercionException::invalidInput(ValuePrinter::print($value) . '; ' . $reason);
    }

    private static function invalidAt(mixed $value, string $path, string $reason): CoercionException
    {
        $at = str_contains($path, '.') || str_contains($path, '[') ? " at \"{$path}\"" : '';

        return CoercionException::invalidInput(ValuePrinter::print($value) . $at . '; ' . $reason);
    }
}
