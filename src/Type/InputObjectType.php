<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

use KaririCode\GraphQL\Definition\Argument;

/**
 * GraphQL input object type definition (GraphQL spec §3.10).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Input objects are the structured equivalent of arguments — they
 * allow complex, nested input data. Input objects can only contain
 * input-eligible types (scalars, enums, other input objects).
 *
 * @see https://spec.graphql.org/October2021/#sec-Input-Objects
 */
final readonly class InputObjectType
{
    /**
     * @param string                   $name   Input type name
     * @param array<string, Argument>  $fields Input field definitions
     * @param string                   $description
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

    public function field(string $name): ?Argument
    {
        return $this->fields[$name] ?? null;
    }
}
