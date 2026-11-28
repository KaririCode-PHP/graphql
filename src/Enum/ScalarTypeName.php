<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

/**
 * GraphQL built-in scalar types (GraphQL spec §3.5.1–3.5.5).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): enum cases are
 * inherently immutable value types.
 *
 * Spec V4.0 §2.1: pure enum — string values via match().
 *
 * These five scalars are always present in every GraphQL schema.
 * Custom scalars (e.g. DateTime, JSON, URL) are defined via
 * user-land ObjectType with serialize/parseValue/parseLiteral.
 *
 * @see https://spec.graphql.org/October2021/#sec-Scalars
 */
enum ScalarTypeName
{
    case Int;
    case Float;
    case String;
    case Boolean;
    case ID;

    /**
     * GraphQL type name as it appears in SDL and introspection.
     */
    public function typeName(): string
    {
        return $this->name;
    }

    /**
     * Whether the scalar represents a numeric type.
     */
    public function isNumeric(): bool
    {
        return match ($this) {
            self::Int, self::Float => true,
            default => false,
        };
    }

    /**
     * The PHP native type that this scalar maps to.
     */
    public function phpType(): string
    {
        return match ($this) {
            self::Int     => 'int',
            self::Float   => 'float',
            self::String  => 'string',
            self::Boolean => 'bool',
            self::ID      => 'string',
        };
    }

    public static function tryFromName(string $name): ?self
    {
        return match ($name) {
            'Int'     => self::Int,
            'Float'   => self::Float,
            'String'  => self::String,
            'Boolean' => self::Boolean,
            'ID'      => self::ID,
            default   => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(
            static fn (self $case): string => $case->typeName(),
            self::cases(),
        );
    }
}
