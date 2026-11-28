<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

/**
 * GraphQL directive locations (GraphQL spec §3.13).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): enum cases are
 * inherently immutable value types.
 *
 * Spec V4.0 §2.1: pure enum.
 *
 * Directives can appear in two categories: executable (within
 * operations) and type system (within SDL). The location determines
 * where a directive is valid.
 *
 * @see https://spec.graphql.org/October2021/#sec-Type-System.Directives
 */
enum DirectiveLocation
{
    // ── Executable Locations ─────────────────────────────────────────────
    case Query;
    case Mutation;
    case Subscription;
    case Field;
    case FragmentDefinition;
    case FragmentSpread;
    case InlineFragment;
    case VariableDefinition;

    // ── Type System Locations ────────────────────────────────────────────
    case Schema;
    case Scalar;
    case Object;
    case FieldDefinition;
    case ArgumentDefinition;
    case Interface;
    case Union;
    case Enum;
    case EnumValue;
    case InputObject;
    case InputFieldDefinition;

    /**
     * Whether this is an executable (operation) location.
     */
    public function isExecutable(): bool
    {
        return match ($this) {
            self::Query, self::Mutation, self::Subscription,
            self::Field, self::FragmentDefinition, self::FragmentSpread,
            self::InlineFragment, self::VariableDefinition => true,
            default => false,
        };
    }

    /**
     * Whether this is a type system (SDL) location.
     */
    public function isTypeSystem(): bool
    {
        return !$this->isExecutable();
    }

    /**
     * SCREAMING_SNAKE_CASE name used in SDL and introspection.
     */
    public function sdlName(): string
    {
        return match ($this) {
            self::Query               => 'QUERY',
            self::Mutation            => 'MUTATION',
            self::Subscription        => 'SUBSCRIPTION',
            self::Field               => 'FIELD',
            self::FragmentDefinition  => 'FRAGMENT_DEFINITION',
            self::FragmentSpread      => 'FRAGMENT_SPREAD',
            self::InlineFragment      => 'INLINE_FRAGMENT',
            self::VariableDefinition  => 'VARIABLE_DEFINITION',
            self::Schema              => 'SCHEMA',
            self::Scalar              => 'SCALAR',
            self::Object              => 'OBJECT',
            self::FieldDefinition     => 'FIELD_DEFINITION',
            self::ArgumentDefinition  => 'ARGUMENT_DEFINITION',
            self::Interface           => 'INTERFACE',
            self::Union               => 'UNION',
            self::Enum                => 'ENUM',
            self::EnumValue           => 'ENUM_VALUE',
            self::InputObject         => 'INPUT_OBJECT',
            self::InputFieldDefinition => 'INPUT_FIELD_DEFINITION',
        };
    }

    public static function fromSdlName(string $name): ?self
    {
        static $map = null;
        $map ??= array_reduce(
            self::cases(),
            static function (array $carry, self $case): array {
                $carry[$case->sdlName()] = $case;
                return $carry;
            },
            [],
        );

        return $map[strtoupper(trim($name))] ?? null;
    }
}
