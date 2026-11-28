<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Schema;

use KaririCode\GraphQL\Contract\Schema;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Enum\ScalarTypeName;
use KaririCode\GraphQL\Type\ObjectType;

/**
 * Immutable GraphQL schema implementation (GraphQL spec §3.3).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): root of the execution
 * pipeline — query → validate → execute.
 *
 * Spec V4.0: final class. Configuration injected via constructor;
 * built-in scalar types are auto-registered.
 *
 * @see https://spec.graphql.org/October2021/#sec-Schema
 */
final class GraphQLSchema implements Schema
{
    /** @var array<string, object> */
    private array $typeMap;

    /**
     * @param ObjectType           $query        Query root type (required)
     * @param ObjectType|null      $mutation     Mutation root type
     * @param ObjectType|null      $subscription Subscription root type
     * @param array<string, object> $types       Additional named types
     */
    public function __construct(
        private readonly ObjectType $query,
        private readonly ?ObjectType $mutation = null,
        private readonly ?ObjectType $subscription = null,
        array $types = [],
    ) {
        $this->typeMap = $this->buildTypeMap($types);
    }

    public function queryType(): ObjectType
    {
        return $this->query;
    }

    public function mutationType(): ?ObjectType
    {
        return $this->mutation;
    }

    public function subscriptionType(): ?ObjectType
    {
        return $this->subscription;
    }

    public function rootTypeFor(OperationType $operation): ?ObjectType
    {
        return match ($operation) {
            OperationType::Query        => $this->query,
            OperationType::Mutation     => $this->mutation,
            OperationType::Subscription => $this->subscription,
        };
    }

    public function type(string $name): ?object
    {
        return $this->typeMap[$name] ?? null;
    }

    public function types(): array
    {
        return $this->typeMap;
    }

    public function hasType(string $name): bool
    {
        return isset($this->typeMap[$name]);
    }

    /**
     * @return array<string, object>
     */
    private function buildTypeMap(array $types): array
    {
        $map = $types;

        // Register root types
        $map[$this->query->name] = $this->query;
        if ($this->mutation !== null) {
            $map[$this->mutation->name] = $this->mutation;
        }
        if ($this->subscription !== null) {
            $map[$this->subscription->name] = $this->subscription;
        }

        // Built-in scalars are always present
        foreach (ScalarTypeName::names() as $scalarName) {
            if (!isset($map[$scalarName])) {
                $map[$scalarName] = ScalarTypeName::tryFromName($scalarName);
            }
        }

        return $map;
    }
}
