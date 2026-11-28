# ADR-001: Parser-Agnostic Execution Engine

## Status

Accepted — V4.0.0

## Date

2026-03-03

## Context

GraphQL execution involves two distinct phases: parsing (SDL/query text → AST) and execution (AST → resolved data). Most GraphQL libraries (webonyx/graphql-php, Lighthouse) couple parsing and execution into a monolithic pipeline.

KaririCode already has a standalone parser package (`kariricode/parser`) with comprehensive conformance coverage. Coupling execution to a specific parser would create unnecessary dependency and prevent using alternative parsers (e.g., compiled parsers, Rust FFI, external pre-parsing services).

## Decision

The `QueryExecutor` accepts pre-parsed operations as associative arrays, not raw query strings. The execution engine has zero knowledge of SDL syntax, tokenization, or AST node types.

```php
$executor->execute(
    OperationType::Query,
    ['user' => ['name' => true, 'email' => true]],  // pre-parsed selections
    variables: ['id' => 42],
);
```

### Separation Boundary

| Concern | Handled By | Package |
|---|---|---|
| SDL parsing, query parsing, validation | `kariricode/parser` | Parser |
| Schema definition, type registry | `kariricode/graphql` | This package |
| Field resolution, coercion, error collection | `kariricode/graphql` | This package |
| Depth limiting, cycle detection | `kariricode/graphql` | This package |

### Type Resolution

The executor resolves string type references (e.g., `'User'`) through the `Schema::type()` method. Wrapper types (`NonNullType`, `ListType`) carry their inner type via the `ofType` property and are unwrapped recursively by `resolveNamedType()`.

## Consequences

### Positive

- Zero coupling to any specific parser implementation.
- The execution engine can be tested with hand-crafted selection arrays — no parsing overhead in unit tests.
- Enables future optimizations: persisted queries, compiled query plans, or pre-parsed query caches.

### Negative

- Consumers must integrate a parser separately to handle raw GraphQL queries.
- The selection array format is an implicit contract — no formal AST type validates it at compile time.

## References

- ARFA 1.3 — P4 (Protocol Agnosticism): the executor does not know how queries arrive.
- GraphQL Specification — §6 (Executing Requests): https://spec.graphql.org/October2021/#sec-Executing-Requests
