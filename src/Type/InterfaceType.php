<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

use KaririCode\GraphQL\Definition\FieldDefinition;

/**
 * GraphQL interface type definition (GraphQL spec §3.7).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Interface types define a set of fields that implementing object
 * types must include. They enable polymorphic queries.
 *
 * @see https://spec.graphql.org/October2021/#sec-Interfaces
 */
final readonly class InterfaceType
{
    /**
     * @param string                        $name   Interface name
     * @param array<string, FieldDefinition> $fields Required field definitions
     * @param string                        $description
     */
    public function __construct(
        public string $name,
        public array $fields = [],
        public string $description = '',
    ) {
    }

    public function hasField(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    public function field(string $name): ?FieldDefinition
    {
        return $this->fields[$name] ?? null;
    }
}
