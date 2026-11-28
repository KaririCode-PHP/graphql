<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

/**
 * GraphQL root operation types (GraphQL spec §3.3).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): enum cases are
 * inherently immutable value types.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): each operation type maps to a
 * Router method string — enabling unified route registration alongside
 * HTTP/WebSocket/SSE/gRPC handlers.
 *
 * Spec V4.0 §2.1: pure enum.
 *
 * A GraphQL schema has up to three root types: Query (required),
 * Mutation (optional), and Subscription (optional). The operation
 * type determines execution semantics — queries are read-only,
 * mutations have side effects, subscriptions are long-lived.
 *
 * @see https://spec.graphql.org/October2021/#sec-Root-Operation-Types
 */
enum OperationType
{
    case Query;
    case Mutation;
    case Subscription;

    /**
     * Router method string for route registration.
     *
     * Convention: "GRAPHQL_*" prefix avoids collision with HTTP methods.
     * Example: $router->route('GRAPHQL_QUERY', '/graphql', $handler)
     */
    public function routerMethod(): string
    {
        return match ($this) {
            self::Query        => 'GRAPHQL_QUERY',
            self::Mutation     => 'GRAPHQL_MUTATION',
            self::Subscription => 'GRAPHQL_SUBSCRIPTION',
        };
    }

    /**
     * SDL keyword for this operation type.
     */
    public function sdlKeyword(): string
    {
        return strtolower($this->name);
    }

    /**
     * Whether this operation type may have side effects.
     */
    public function hasSideEffects(): bool
    {
        return match ($this) {
            self::Query => false,
            self::Mutation, self::Subscription => true,
        };
    }

    /**
     * Whether this operation type produces a single result.
     */
    public function isSingleResult(): bool
    {
        return match ($this) {
            self::Query, self::Mutation => true,
            self::Subscription => false,
        };
    }

    public static function fromSdlKeyword(string $keyword): ?self
    {
        return match (strtolower(trim($keyword))) {
            'query'        => self::Query,
            'mutation'     => self::Mutation,
            'subscription' => self::Subscription,
            default        => null,
        };
    }
}
