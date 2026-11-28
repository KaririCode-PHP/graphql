<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

use KaririCode\GraphQL\Definition\FieldDefinition;

/**
 * GraphQL object type definition (GraphQL spec §3.6).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class with static factories.
 *
 * Object types represent a concrete entity with named fields.
 * Each field has a type, optional arguments, and a resolver.
 * Objects may implement one or more interfaces.
 *
 * @see https://spec.graphql.org/October2021/#sec-Objects
 */
final readonly class ObjectType
{
    /**
     * @param string                        $name        Type name
     * @param array<string, FieldDefinition> $fields     Field definitions
     * @param string                        $description Type description
     * @param list<string>                  $interfaces  Implemented interface names
     */
    public function __construct(
        public string $name,
        public array $fields = [],
        public string $description = '',
        public array $interfaces = [],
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

    /**
     * @return list<string>
     */
    public function fieldNames(): array
    {
        return array_keys($this->fields);
    }

    public function implementsInterface(string $name): bool
    {
        return in_array($name, $this->interfaces, true);
    }
}
