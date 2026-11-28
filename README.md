# KaririCode GraphQL

Parser-agnostic GraphQL execution engine for PHP 8.4+ with spec-compliant type system, depth-limited field resolution, DataLoader batching, and Router V4.1 integration.

## Overview

KaririCode GraphQL separates execution from parsing. The `QueryExecutor` accepts pre-parsed selection arrays and resolves them against a typed schema. Parsing is delegated to `kariricode/parser` or any external GraphQL parser (ARFA 1.3 P4).

## Features

- **Parser-agnostic** — execution engine accepts pre-parsed AST, not query strings
- **Full type system** — ObjectType, InterfaceType, UnionType, EnumType, InputObjectType, List/NonNull wrappers
- **Depth limiting** — configurable max depth with clear error reporting
- **Partial results** — non-fatal field errors collected alongside resolved data
- **DataLoader** — batch-loading pattern to solve N+1 queries
- **Router integration** — `GraphQLNormalizer` bridges to Router V4.1 protocol-agnostic matching
- **Default resolvers** — property access, getter methods, and array keys (§6.4.1)
- **Zero external deps** — only `kariricode/contract` required

## Installation

```bash
composer require kariricode/graphql
```

## Quick Start

```php
use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Execution\QueryExecutor;
use KaririCode\GraphQL\Schema\GraphQLSchema;
use KaririCode\GraphQL\Type\ObjectType;

$schema = new GraphQLSchema(
    new ObjectType('Query', [
        'hello' => new FieldDefinition('hello', 'String',
            resolver: fn () => 'world',
        ),
        'user' => new FieldDefinition('user', 'User',
            resolver: fn ($root, $args) => ['name' => 'Alice', 'email' => 'alice@example.com'],
        ),
    ]),
    types: [
        'User' => new ObjectType('User', [
            'name' => new FieldDefinition('name', 'String'),
            'email' => new FieldDefinition('email', 'String'),
        ]),
    ],
);

$executor = new QueryExecutor($schema, maxDepth: 10);
$result = $executor->execute(
    OperationType::Query,
    ['user' => ['name' => true, 'email' => true]],
);

// $result->data === ['user' => ['name' => 'Alice', 'email' => 'alice@example.com']]
```

## Type System

```php
use KaririCode\GraphQL\Type\{ObjectType, EnumType, InterfaceType, UnionType, InputObjectType, ListType, NonNullType};

// Non-null list of users: [User!]!
$type = new NonNullType(new ListType(new NonNullType('User')));

// Enum
$status = new EnumType('Status', ['ACTIVE', 'INACTIVE', 'SUSPENDED']);

// Interface
$node = new InterfaceType('Node', [
    'id' => new FieldDefinition('id', 'ID'),
]);
```

## Router Integration

```php
use KaririCode\GraphQL\Integration\GraphQLNormalizer;

$normalizer = new GraphQLNormalizer('/graphql');

// Register routes
$router->route('GRAPHQL_QUERY', '/graphql', $queryHandler);
$router->route('GRAPHQL_MUTATION', '/graphql', $mutationHandler);
```

## Error Handling

| Exception | When |
|---|---|
| `ExecutionException::maxDepthExceeded()` | Query depth exceeds limit |
| `ExecutionException::fieldResolutionFailed()` | Resolver threw an exception |
| `GraphQLException::typeNotFound()` | Type reference unresolvable |
| `GraphQLException::schemaValidation()` | Invalid schema definition |

## Testing

```bash
./vendor/bin/phpunit
```

## Documentation

| Document | Location |
|---|---|
| ADR-001: Parser-Agnostic Execution | `docs/adr/ADR-001-parser-agnostic-execution.md` |
| ADR-002: Router Integration | `docs/adr/ADR-002-router-integration.md` |
| SPEC-001: Architecture | `docs/spec/SPEC-001-graphql-architecture.md` |

## License

MIT License. See [LICENSE](LICENSE) for details.
