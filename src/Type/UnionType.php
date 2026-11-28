<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

/**
 * GraphQL union type definition (GraphQL spec §3.8).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Union types represent an object that could be one of several
 * object types. Unlike interfaces, union members need not share
 * any common fields.
 *
 * @see https://spec.graphql.org/October2021/#sec-Unions
 */
final readonly class UnionType
{
    /**
     * @param string       $name        Union name
     * @param list<string> $memberNames Object type names in this union
     * @param string       $description
     */
    public function __construct(
        public string $name,
        public array $memberNames = [],
        public string $description = '',
    ) {
    }

    public function hasMember(string $typeName): bool
    {
        return in_array($typeName, $this->memberNames, true);
    }

    public function memberCount(): int
    {
        return count($this->memberNames);
    }
}
