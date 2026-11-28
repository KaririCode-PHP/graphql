<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Type\ObjectType;

/**
 * GraphQL schema contract (GraphQL spec §3.3).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): the schema is the root
 * of the execution pipeline — query → validate → execute.
 *
 * Spec V4.0 §1.3: interface without "Interface" suffix.
 *
 * A schema defines the capabilities of a GraphQL server: the types
 * available, the root operation entry points, and the directives
 * supported. Every schema has at least a Query root type.
 *
 * @see https://spec.graphql.org/October2021/#sec-Schema
 */
interface Schema
{
    public function queryType(): ObjectType;

    public function mutationType(): ?ObjectType;

    public function subscriptionType(): ?ObjectType;

    /**
     * Resolve root type for a given operation.
     */
    public function rootTypeFor(OperationType $operation): ?ObjectType;

    /**
     * Look up any named type in the schema.
     */
    public function type(string $name): ?object;

    /**
     * @return array<string, object>
     */
    public function types(): array;

    public function hasType(string $name): bool;
}
