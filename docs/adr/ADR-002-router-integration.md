# ADR-002: Router Integration via String-Based Protocol Methods

## Status

Accepted — V4.0.0

## Date

2026-03-03

## Context

GraphQL uses a single endpoint (`/graphql`) for all operations. The operation type (Query, Mutation, Subscription) determines behavior, not the HTTP method or URI path. This conflicts with traditional route-per-endpoint patterns.

KaririCode Router V4.1 uses raw `(string method, string uri)` pairs for matching (ADR-002 in Router). This protocol-agnostic design enables non-HTTP protocols to participate in routing.

## Decision

Map GraphQL operation types to synthetic router method strings via `GraphQLNormalizer`:

| Operation | Router Method | Router URI |
|---|---|---|
| Query | `GRAPHQL_QUERY` | `/graphql` |
| Mutation | `GRAPHQL_MUTATION` | `/graphql` |
| Subscription | `GRAPHQL_SUBSCRIPTION` | `/graphql` |

Route registration:

```php
$router->route('GRAPHQL_QUERY', '/graphql', $queryHandler);
$router->route('GRAPHQL_MUTATION', '/graphql', $mutationHandler);
$router->route('GRAPHQL_SUBSCRIPTION', '/graphql', $subscriptionHandler);
```

### Normalizer Contract

`GraphQLNormalizer` implements `RequestNormalizer` from kariricode/router. The dependency direction is GraphQL → Router (never reversed). The router package has zero knowledge of GraphQL.

### Detection Strategy

`canNormalize()` checks for an `operationType()` method first, then a public `operationType` property of type `OperationType`. `normalize()` follows the same priority to maintain consistency.

### Custom Endpoint

The default endpoint `/graphql` is configurable via the constructor for applications that mount GraphQL at alternate paths (e.g., `/api/v2/graphql`).

## Consequences

### Positive

- GraphQL participates in the router's middleware pipeline, method-not-allowed detection, and route caching.
- Multiple GraphQL endpoints can coexist (e.g., public `/graphql` and internal `/admin/graphql`).
- Subscription routing enables different handlers for real-time vs request-response operations.

### Negative

- The synthetic method strings (`GRAPHQL_QUERY`) have no HTTP semantics — HTTP-specific middleware must be aware they are not real HTTP methods.

## References

- ARFA 1.3 — P4 (Protocol Agnosticism)
- GraphQL over HTTP specification: https://graphql.github.io/graphql-over-http/
