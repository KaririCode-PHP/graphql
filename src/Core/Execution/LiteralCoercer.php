<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use Throwable;
use UnitEnum;

use function array_key_exists;
use function is_array;
use function is_scalar;

// ── Execution: LiteralCoercer ────────────────────────────────────────
// The literals of an operation, coerced to the types the schema declares.
// ─────────────────────────────────────────────────────────────────────

/**
 * Coerces what the document writes: the arguments of a field, and one
 * literal, with each Variable replaced by its coerced value. ValueCoercer
 * states the rules. `$isReusable` tells whether the arguments coerced last
 * may be given to several resolvers: false when a scalar built an object
 * other than an enum case, or a resource, because one resolver could change
 * what the next one reads. The values of the variables and the defaults of
 * the schema do not count: every resolver receives the same ones anyway.
 *
 * @internal
 *
 * Preconditions: the operation passed validation, so every type named is
 * a known input type.
 *
 * Thread-safety: holds the state of one coercion; never shared.
 *
 * Side effects: none, if the custom scalars' parsers have none.
 *
 * Example:
 *
 *     $arguments = $literals->arguments($definition->arguments, $node->arguments, $variables);
 *
 * References: GraphQL October 2021 §6.4.1 (CoerceArgumentValues) and
 * §3.10 (input coercion); ADR-011.
 */
final class LiteralCoercer
{
    public private(set) bool $isReusable = true;

    public function __construct(
        private readonly Schema $schema,
    ) {}

    /**
     * @param list<Argument> $definitions
     * @param array<string, mixed> $nodes
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    public function arguments(array $definitions, array $nodes, array $variables): array
    {
        $this->isReusable = true;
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
            $type instanceof LeafType => $node instanceof EnumLiteral ? throw InvalidInputValueException::unexpectedEnumLiteral(value: $node, type: Notation::of($type)) : $this->scalar(type: $type, value: $node),
            default => throw InvalidInputValueException::notAnInputType(value: $node, path: '', type: Notation::of($type)),
        };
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

            if (($value === null || $value === Undefined::Value) && $itemType instanceof NonNullType) {
                throw InvalidInputValueException::nullForNonNull(value: null, path: '', type: Notation::of($itemType));
            }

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

    private function scalar(LeafType $type, mixed $value): mixed
    {
        /** @var mixed $parsed Psalm reports a mixed assignment without it; a custom scalar parses to any value (E-077). */
        $parsed = self::leaf(type: $type, value: $value, node: $value);
        $this->isReusable = $this->isReusable && self::isImmutable($parsed);

        return $parsed;
    }

    /** Scalars, null, enum cases and arrays of them; an object may change, and a resource has a position. */
    private static function isImmutable(mixed $value): bool
    {
        if (!is_array($value)) {
            return $value === null || is_scalar($value) || $value instanceof UnitEnum;
        }

        /** @var mixed $item Psalm reports a mixed assignment without it; a parsed value holds any items (E-077). */
        foreach ($value as $item) {
            if (!self::isImmutable($item)) {
                return false;
            }
        }

        return true;
    }

    private static function leaf(LeafType $type, mixed $value, mixed $node): mixed
    {
        try {
            return $type->parseValue($value);
        } catch (Throwable $error) {
            throw InvalidInputValueException::notParsed(value: $node, path: '', type: Notation::of($type), previous: $error);
        }
    }
}
