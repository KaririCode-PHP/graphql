# SPEC-001: GraphQL Architecture Specification

## Version

4.0.0 — 2026-03-03

## Abstract

KaririCode\GraphQL is a parser-agnostic GraphQL execution engine for PHP 8.4+. It provides schema definition, type system, field resolution, error collection, and Router V4.1 integration. Parsing is delegated to kariricode/parser or any external GraphQL parser.

---

## 1. Architecture Overview

```
┌─────────────────────────────────────────────────────────────────────┐
│                       QueryExecutor                                  │
│  execute(operation, selections, variables, rootValue, context)       │
│                                                                     │
│  ┌───────────────────┐  ┌───────────────────┐  ┌────────────────┐  │
│  │   FieldResolver    │  │  ExecutionContext   │  │  GraphQLError   │  │
│  │  explicit/default  │  │  schema+vars+ctx   │  │  error collect  │  │
│  └───────────────────┘  └───────────────────┘  └────────────────┘  │
└─────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────┐
│                        Schema Layer                                  │
│  GraphQLSchema → TypeRegistry → ObjectType, InterfaceType, etc.     │
└─────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────┐
│                     Integration                                      │
│  GraphQLNormalizer → Router V4.1 (GRAPHQL_QUERY, GRAPHQL_MUTATION)  │
└─────────────────────────────────────────────────────────────────────┘
```

### Execution Flow

```
1. QueryExecutor::execute(operation, selections, variables)
2. Resolve root type from schema (Query, Mutation, Subscription)
   2a. Missing root type → ExecutionResult::error()
3. resolveFields(rootType, rootValue, selections, context, depth=0)
   3a. For each field in selections:
       - Lookup FieldDefinition on ObjectType
       - Missing field → collect GraphQLError, continue
       - Resolve via FieldResolver (explicit resolver or default)
       - Nested selections → resolveNamedType() to unwrap wrappers
       - Recurse into child ObjectType
       - Exception → collect error, set field to null
   3b. Depth exceeds maxDepth → throw ExecutionException
4. Return ExecutionResult (success | partial | error)
```

---

## 2. Type System

| Type | Role | Spec Reference |
|---|---|---|
| `ObjectType` | Named type with field definitions and resolvers | §3.6 |
| `InterfaceType` | Abstract type defining shared fields | §3.7 |
| `UnionType` | Union of named object types | §3.8 |
| `EnumType` | Enumeration of allowed values | §3.9 |
| `InputObjectType` | Structured input arguments | §3.10 |
| `ListType` | Wrapper: list of inner type `[T]` | §3.11 |
| `NonNullType` | Wrapper: non-nullable `T!` | §3.11 |

### Wrapper Unwrapping

`QueryExecutor::resolveNamedType()` recursively unwraps `NonNullType` and `ListType` via their `ofType` property (not method) to find the underlying named type for nested field resolution.

---

## 3. Contracts

| Interface | Responsibility |
|---|---|
| `Schema` | `rootTypeFor(OperationType)`, `type(name)`, `types()` |
| `TypeRegistry` | `register(name, type)`, `get(name)`, `has(name)` |
| `Resolver` | `__invoke(rootValue, args, context, info): mixed` |

---

## 4. Field Resolution (§6.4.1)

`FieldResolver` follows the GraphQL spec resolution order:

1. Explicit resolver callable on `FieldDefinition` → invoke with (rootValue, args, context, info)
2. Object property access on rootValue
3. Getter method (`getName()` convention) on rootValue
4. Array key access on rootValue
5. Return null

---

## 5. Error Model

### GraphQLError

Spec-compliant error object with message, path, locations, and extensions. Collected during execution — non-fatal field errors produce partial results.

### ExecutionException

| Factory | When |
|---|---|
| `maxDepthExceeded(depth)` | Query depth exceeds configured limit |
| `fieldResolutionFailed(field, type)` | Resolver threw an exception |
| `invalidVariableType(var, expected)` | Variable type mismatch |
| `missingRequiredVariable(var)` | Required variable not provided |

### GraphQLException

| Factory | When |
|---|---|
| `schemaValidation(message)` | Schema definition error |
| `typeNotFound(typeName)` | Type reference cannot be resolved |

---

## 6. DataLoader

`DataLoader` implements the batch-loading pattern to solve the N+1 query problem. Resolvers enqueue keys; the loader batches them into a single fetch when the event loop ticks.

---

## 7. Router Integration

`GraphQLNormalizer` maps `OperationType` → synthetic router method:

| OperationType | Router Method |
|---|---|
| Query | `GRAPHQL_QUERY` |
| Mutation | `GRAPHQL_MUTATION` |
| Subscription | `GRAPHQL_SUBSCRIPTION` |

All operations route to the configured endpoint (default `/graphql`).

---

## 8. ARFA 1.3 Compliance

| Principle | Implementation |
|---|---|
| P1 (Immutable State) | All types, definitions, errors are `final readonly` |
| P2 (Reactive Flow) | Execution pipeline: resolve → collect → coerce per field |
| P4 (Protocol Agnosticism) | Parser-agnostic executor, Router via GraphQLNormalizer |
