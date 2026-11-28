<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

/**
 * GraphQL enum type definition (GraphQL spec §3.9).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Enum types restrict input to a set of allowed string values.
 * Each value may carry an optional description and deprecation
 * reason for introspection.
 *
 * @see https://spec.graphql.org/October2021/#sec-Enums
 */
final readonly class EnumType
{
    /**
     * @param string                            $name   Enum name
     * @param array<string, array{description?: string, deprecationReason?: string}> $values
     * @param string                            $description
     */
    public function __construct(
        public string $name,
        public array $values = [],
        public string $description = '',
    ) {
    }

    public function hasValue(string $value): bool
    {
        return isset($this->values[$value]);
    }

    /**
     * @return list<string>
     */
    public function valueNames(): array
    {
        return array_keys($this->values);
    }

    public function isDeprecated(string $value): bool
    {
        return isset($this->values[$value]['deprecationReason']);
    }
}
