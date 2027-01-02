# KaririCode GraphQL

[![CI](https://github.com/KaririCode-PHP/graphql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/graphql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/graphql)](https://packagist.org/packages/kariricode/graphql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

GraphQL execution over a typed operation model, with request limits, DataLoader batching and masked errors.

A GraphQL endpoint lets each client choose its fields, and that freedom has a
price: a nested query can exhaust the server, a list can start one database
query per row, and a careless exception can show internals to a stranger. This
library executes queries and mutations against a schema written in PHP, with
limits on depth and size, batching, and masked errors. Use it for one API that serves web and mobile
clients, a back office that joins several data sources in one request, or a set
of stored operations that your application runs by name.

It needs no framework and no running service. It does not read GraphQL text: a
parser that you choose turns the text into the operation values that this
library checks and runs, and operations built in PHP need no parser at all.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [The operation model](#the-operation-model)
- [Types and schema](#types-and-schema)
- [Execution](#execution)
- [Deferred values and DataLoader](#deferred-values-and-dataloader)
- [Errors in responses](#errors-in-responses)
- [Router integration](#router-integration)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Upgrading from 5.x](#upgrading-from-5x)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

You describe the types once, at boot, and a schema that breaks the rules of
GraphQL fails there instead of on a request. For each request, the executor
checks the operation against the schema and the limits, coerces the variables,
calls your resolvers, and returns the `data` and `errors` of the response. A
resolver is a closure or a class that your container builds.

| You want to | Use | See |
|---|---|---|
| expose arrays, rows or objects as a graph | object types with default resolvers | [Types and schema](#types-and-schema) |
| accept input that is already typed when a resolver runs | arguments, input types, custom scalars | [Types and schema](#types-and-schema) |
| refuse a query that is too deep or too large | execution limits | [Execution](#execution) |
| load the authors of 50 posts in one call | a data loader | [Deferred values and DataLoader](#deferred-values-and-dataloader) |
| show the client a clear error, and log the rest | client-safe exceptions, `onError` | [Errors in responses](#errors-in-responses) |
| send queries and mutations to different handlers | the router integration | [Router integration](#router-integration) |
| run a stored operation without parsing text | the operation model | [The operation model](#the-operation-model) |

**Boundaries.** The engine knows no HTTP and no database. Your application
brings the parser, reads the request body, decides what each user may see inside
the resolvers, bounds the size of lists, and writes the response. The
neighbouring packages are [http](https://github.com/KaririCode-PHP/http) for the
messages and [router](https://github.com/KaririCode-PHP/router) for the routes;
for resource-style APIs, see
[rest-api](https://github.com/KaririCode-PHP/rest-api).

## Features

**Describing the API**

- **Type system.** The five built-in scalars and your own, enums (from names,
  from values or from a PHP enum), objects, interfaces, unions, input objects,
  lists and non-null. A type may be referenced by name before it exists, so
  types can point at each other. [Types and schema](#types-and-schema)
- **Schema checks at build time.** Names, field and argument types, interface
  implementations, union members and empty types. Each broken rule has its own
  exception. [Errors](#errors)
- **Resolvers.** A closure, a class that implements `Resolver`, or none: a field
  without one reads an array key or a public property, and never calls an
  accessor method.
  [Types and schema](#types-and-schema)

**Accepting a request**

- **Operation model.** Queries and mutations as PHP values: fields, aliases,
  inline fragments, `@skip` and `@include`, variables and literals. A parser
  builds them, or your code does.
  [The operation model](#the-operation-model),
  [ADR-001](docs/adr/ADR-001-parser-agnostic-execution.md)
- **Validation.** Fields, arguments, selections, fragment conditions, field
  merging, variables and literals are checked before any resolver runs. The
  validator also works alone, to check stored operations in a test, say.
  [ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)
- **Limits.** Depth of the fields, 15 by default, and number of selections
  (fields and inline fragments), 1000 by default, number of values in
  arguments, 5,000 by default, and length of a name, 256 characters by
  default. The nesting of inline fragments, argument values
  and variable types is limited too, and all of it is checked before anything
  else. [Execution](#execution),
  [ADR-011](docs/adr/ADR-011-what-the-limits-count.md)
- **Coercion.** Variables and arguments become values of their declared types,
  with defaults; unknown input fields and wrong types are refused.
  [Types and schema](#types-and-schema)

**Running it**

- **Partial results.** A field that fails becomes null with one error at its
  path; a non-null field passes the null to its parent. The root fields of a
  mutation run one after another. [Execution](#execution)
- **Batching.** A resolver may return a value to be computed later. A data loader
  collects the keys that one level of the query asks for, fetches them in chunks
  (100 keys by default) and keeps them while the loader lives.
  [Deferred values and DataLoader](#deferred-values-and-dataloader)
- **Masked errors.** An unexpected exception reaches the client as "Internal
  server error."; one that you mark as client-safe keeps its message, and one of
  a kariricode/contract family that the caller can act on keeps its category. Of
  those, a validation, protocol or not-found exception also shows its own
  message, so write it for the client.
  `onError` receives every field error. [Errors in responses](#errors-in-responses)

**Connecting it**

- **Router integration.** For [kariricode/router](https://github.com/KaririCode-PHP/router):
  queries and mutations get a route method each, from any PSR-7 request that
  carries the operation, and a mutation is accepted only from POST.
  [Router integration](#router-integration)
- **Helpers for a parser or a tool.** Check a GraphQL name, print a type or a
  literal in GraphQL notation, compare types, and list the types that a schema
  reaches. [SPEC-001](docs/spec/SPEC-001-graphql-architecture.md)

## Requirements

PHP 8.4 or later with `ext-mbstring`; the runtime needs `kariricode/exception` ^3.0,
`kariricode/router` ^6.0 and `psr/http-message` ^2.0.

## Installation

```bash
composer require kariricode/graphql
```

## Usage

This file is complete: save it beside `vendor/` and run it. It describes a small
schema over an array, builds the operation in PHP, and prints the response.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\GraphQL\Core\Definition\{Argument, FieldDefinition};
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Language\{Field, Operation, Variable, VariableDefinition};
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\{ListType, NonNullType, ObjectType};

$users = [1 => ['id' => 1, 'name' => 'Ana', 'friends' => [2]], 2 => ['id' => 2, 'name' => 'Bia', 'friends' => [1]]];

$user = new ObjectType('User', [
    new FieldDefinition('id', new NonNullType('ID')),
    new FieldDefinition('name', 'String'),
    new FieldDefinition('friends', new ListType('User'), resolver: static fn (array $u): array => array_map(static fn (int $id): array => $users[$id], $u['friends'])),
]);
$schema = new Schema(
    query: new ObjectType('Query', [
        new FieldDefinition('user', 'User', [new Argument('id', new NonNullType('ID'))], resolver: static fn (mixed $root, array $args): ?array => $users[(int) $args['id']] ?? null),
    ]),
    types: [$user],
);

// query ($id: ID!) { user(id: $id) { name friends { name } } }
$operation = new Operation(
    OperationType::Query,
    [new Field('user', ['id' => new Variable('id')], [new Field('name'), new Field('friends', selectionSet: [new Field('name')])])],
    variables: [new VariableDefinition('id', new NonNullType('ID'))],
);

$result = (new Executor($schema))->execute($operation, variables: ['id' => '1']);
assert(!$result->hasErrors());
assert($result->toResponse() === ['data' => ['user' => ['name' => 'Ana', 'friends' => [['name' => 'Bia']]]]]);
echo json_encode($result->toResponse(), JSON_THROW_ON_ERROR);
// {"data":{"user":{"name":"Ana","friends":[{"name":"Bia"}]}}}
```

## The operation model

A parser turns the text of a request into an `Operation`. Argument
values are literals: null, booleans, numbers, strings, lists, maps for
input objects, `EnumLiteral` for enum values and `Variable` for
variables. A named fragment spread becomes an `InlineFragment` with the
fragment's type condition. A `Location` on a field gives errors their
`locations`.

```php
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Variable;

// { search { __typename ... on Post { title } } }
new Field('search', selectionSet: [new Field('__typename'), new InlineFragment([new Field('title')], typeCondition: 'Post')]);

// users(filter: {role: ADMIN, first: $n}) @include(if: $withUsers) { id }
new Field('users', ['filter' => ['role' => new EnumLiteral('ADMIN'), 'first' => new Variable('n')]], [new Field('id')], directives: [new Directive('include', ['if' => new Variable('withUsers')])]);
```

## Types and schema

```php
// illustrative — the Role enum and the resolvers are your application's
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\InterfaceType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\ScalarType;
use KaririCode\GraphQL\Core\Type\UnionType;

$node = new InterfaceType('Node', [new FieldDefinition('id', new NonNullType('ID'))]);
$role = EnumType::fromEnum('Role', Role::class);            // or new EnumType('Role', ['ADMIN', 'GUEST'])
$post = new ObjectType('Post', [
    new FieldDefinition('id', new NonNullType('ID')),
    new FieldDefinition('title', new NonNullType('String')),
], interfaces: ['Node'], isTypeOf: static fn (mixed $value): bool => $value instanceof PostRow);
$filter = new InputObjectType('PostFilter', [new Argument('author', 'ID'), new Argument('first', 'Int', defaultValue: 10)]);
$search = new UnionType('SearchResult', ['User', 'Post']);
$date = new ScalarType('Date', serializer: $toIso, parser: $fromIso);

$schema = new Schema(query: $query, mutation: $mutation, types: [$node, $role, $post, $filter, $search, $date]);
```

A field without a resolver reads the key of its name from an array or
`ArrayAccess` source, or the public property of its name from an
object, whose `get` hook runs only for a selected field; it never calls a
method (ADR-001). An interface or union finds
the object type of a value through `resolveType`, the possible types'
`isTypeOf`, or a `__typename` key or property. The schema throws a
`SchemaException` for a rule it breaks. A custom scalar refuses a value with
`InvalidInputValueException::notRepresentable()` from its parser and
`InvalidOutputValueException::notRepresentable()` from its serializer
([Errors](#errors)).

## Execution

```php
// illustrative — $schema is the schema of the previous example
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Execution\Executor;

$executor = new Executor(
    $schema,
    new ExecutionLimits(maxDepth: 10, maxFields: 500, maxValues: 2_000, maxNameLength: 100),
    onError: static fn (\Throwable $e, array $path) => $logger->error($e->getMessage(), ['path' => $path]),
);
$result = $executor->execute($operation, variables: $request['variables'] ?? [], rootValue: null, context: $context);
```

`execute()` does not throw. A request that fails validation or variable
coercion has `errors` and no `data`; an executed one has `data`, with
null and an error where a field failed. Mutation root fields run one
after another. `onError` receives the errors of fields; the errors of a
rejected request are only in the result. A failure inside `onError` itself is
ignored, so a broken logger does not break the response.

## Deferred values and DataLoader

```php
use KaririCode\GraphQL\Core\DataLoader\DataLoader;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\{Deferred, Executor};
use KaririCode\GraphQL\Core\Language\{Field, Operation};
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\{ListType, ObjectType};
use KaririCode\GraphQL\Enum\OperationType;

$posts = [['title' => 'First', 'authorId' => 1], ['title' => 'Second', 'authorId' => 2], ['title' => 'Third', 'authorId' => 1]];
$user = new ObjectType('User', [new FieldDefinition('name', 'String')]);
$post = new ObjectType('Post', [
    new FieldDefinition('title', 'String'),
    new FieldDefinition('author', 'User', resolver: static fn (array $post, array $args, array $context): Deferred => $context['users']->load($post['authorId'])),
]);
$schema = new Schema(
    query: new ObjectType('Query', [new FieldDefinition('posts', new ListType('Post'), resolver: static fn (): array => $posts)]),
    types: [$post, $user],
);

// One loader per request; the batch function returns [key => value].
$batches = [];
$users = new DataLoader(static function (array $ids) use (&$batches): array {
    $batches[] = $ids;                                   // SELECT … WHERE id IN (…)

    return array_intersect_key([1 => ['name' => 'Ana'], 2 => ['name' => 'Bia']], array_flip($ids));
});

// { posts { title author { name } } }
$operation = new Operation(OperationType::Query, [new Field('posts', selectionSet: [new Field('title'), new Field('author', selectionSet: [new Field('name')])])]);
$response = (new Executor($schema))->execute($operation, context: ['users' => $users])->toResponse();

assert($response['data']['posts'][2] === ['title' => 'Third', 'author' => ['name' => 'Ana']]);
assert($batches === [[1, 2]]);                           // three posts, one batch
```

The executor runs Deferred values after every field of the level has
been resolved, so the authors of all posts load in one call. Results
are cached per loader: create the loaders per request, in the context.
After a write, `clear()` or `clearAll()` makes the next read load again, also
one whose `Deferred` exists already.

## Errors in responses

| Code (`extensions.code`) | When |
|---|---|
| `GRAPHQL_VALIDATION_FAILED` | the operation breaks a validation rule or a limit |
| `BAD_USER_INPUT` | a variable or argument does not coerce |
| `NOT_FOUND`, `UNAUTHENTICATED`, `PERMISSION_DENIED`, `VALIDATION`, `PROTOCOL`, `CONFLICT`, `RESOURCE_EXHAUSTED` | a resolver threw an exception of that kariricode/contract family; `reason` holds the component's code and `retryAfterSeconds` the delay, when known ([ADR-008](docs/adr/ADR-008-failure-codes-for-client-faults.md)) |
| `INTERNAL_SERVER_ERROR` | any other resolver failure, a value that did not serialize, a non-null field that was null |
| your own | a `ClientSafe` exception's `extensions()` |

A response lists its first 100 errors; when there are more, one last entry says
so. A name that the client chose is cut at 64 characters in a message and in the
`path` of an error, and "…" marks the cut. `onError` receives every field error
([ADR-012](docs/adr/ADR-012-how-much-the-errors-of-a-response-hold.md)).

```php
// illustrative — a class of your application
final class PostNotFound extends DomainException implements ClientSafe
{
    public function clientMessage(): string { return 'Post not found.'; }
    public function extensions(): array { return ['code' => 'NOT_FOUND']; }
}
```

## Router integration

```php
// illustrative — needs kariricode/router and your handler
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Integration\GraphQLNormalizer;

$routes->route([OperationType::Query->routerMethod(), OperationType::Mutation->routerMethod()], '/graphql', $handler);

// in the middleware that parsed the body:
$request = $request->withAttribute(GraphQLNormalizer::ATTRIBUTE, $operation);
$normalized = (new GraphQLNormalizer())->normalize($request); // GRAPHQL_QUERY /graphql
```

A mutation is claimed only from POST.

## Limits

- Subscriptions are rejected (the router method exists) and there is no introspection (`__schema`, `__type`): tools that rely on it (GraphiQL, code generators) need a schema file from the application ([ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)).
- Named fragments arrive expanded by the parser, directives other than `@skip` and `@include` are rejected, and an interface cannot implement another interface ([ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)).
- The validator checks the subset of the specification that execution relies on, and field merging for names and arguments only: two merged fields with different sub-selection shapes run with the first one's arguments, where the specification would reject the operation ([ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)).
- A selection whose fields are all left out by `@skip` or `@include` is an empty `stdClass` in `ExecutionResult::$data`, so `json_encode()` writes `{}`; every other object is an array.
- The package does not parse GraphQL text and ships no adapter for a parser: the application maps the parser's output to the operation model, and bounds the text it reads ([ADR-001](docs/adr/ADR-001-parser-agnostic-execution.md)).
- Depth (default 15), selections (default 1000), values (default 5,000) and the length of a name (default 256 characters) are bounded, with each named fragment counted wherever the parser expands it; there is no cost analysis, no time limit, and the size of a list that a resolver returns is not counted, so bound lists in the resolvers with an argument such as `first` ([ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)).
- An inline fragment counts as one selection, and one path holds at most twice `maxDepth` of them. Argument values nest at most 512 levels and a variable type has at most 32 list and non-null wrappers; these two limits are fixed ([ADR-011](docs/adr/ADR-011-what-the-limits-count.md)). `maxValues` counts each argument, directive and variable default, and each member of a list or input object. It does not count the values of the variables, which are as many and nest as deep as your JSON decoder allows: bound the size of the request, and send long lists as variables.
- The arguments of a field are coerced once per execution, however many objects hold the field, unless a custom scalar builds an object for them, such as a date: they are then coerced again for each object, so that no resolver sees a change made by another one. The default of `maxValues` allows for that: 5,000 dates in a field under a list of 100 items are built 500,000 times. Raise it with that product in mind ([ADR-011](docs/adr/ADR-011-what-the-limits-count.md)).
- `maxNameLength` covers fields, aliases, arguments, input fields, variables, types, directives and enum values. The response repeats an alias or a field name in every object, so its size still follows from the number of fields and the lists that your resolvers return ([ADR-011](docs/adr/ADR-011-what-the-limits-count.md)).
- Deferred values batch I/O but run it synchronously, not in parallel, and only resolvers written for `load()` batch ([ADR-006](docs/adr/ADR-006-deferred-values-and-batching.md)). A loader keeps what it loaded, failures included, until it is cleared: one that outlives a request can serve one user's data to another.
- A response lists 100 errors at most, plus one entry that says there are more, so a failed field may be null without an entry of its own. A `path` cuts response keys at 64 characters: a client that looks a field up by it needs shorter aliases ([ADR-012](docs/adr/ADR-012-how-much-the-errors-of-a-response-hold.md)).
- Authorization is the resolvers' work. The absence of introspection does not hide the schema: a validation error tells the client whether a field exists on a type ([SECURITY.md](SECURITY.md)).
- A mutation is claimed only from POST ([ADR-002](docs/adr/ADR-002-router-integration.md)).

## Architecture

```text
Executor::execute(operation, variables, root, context)
  ├── OperationValidator     limits, then the rules of §5     → errors, no data
  ├── ValueCoercer           variables                         → errors, no data
  └── Run                    collect, resolve, complete, Deferred queue
        └── ExecutionResult  data + field errors (masked unless ClientSafe or a client fault)
```

ADRs in [docs/adr](docs/adr), the specification in
[docs/spec/SPEC-001-graphql-architecture.md](docs/spec/SPEC-001-graphql-architecture.md).

## Errors

Every failure is a final class that implements `GraphQLException`, carries
a `GqlCode` and is built only by its named constructors, one per rule
(KaririCode Specification 4.8.1 §8.4, [ADR-009](docs/adr/ADR-009-one-class-per-failure.md)).
Messages start with `[GQL_<code>]` and name what the schema defines; a value
a client sent, such as a name in its document or an input value, stays out
of the message and lives in the typed data of the failure (`$name`,
`$value`, `$path`). A `catch` of `SchemaException`,
`InvalidOperationException` or `CoercionException` takes every failure of
its block, and the three coercion failures are `ClientSafe`: the response
error carries their client message, worded as graphql-js words it.

| Code | Class | Interface | Family | Named constructors |
|---|---|---|---|---|
| 2601 | `InvalidTypeSystemNameException` | `SchemaException` | Configuration | `notAName()` |
| 2602 | `ReservedTypeSystemNameException` | `SchemaException` | Configuration | `introspectionPrefix()`, `literalEnumValue()` |
| 2603 | `DuplicateTypeException` | `SchemaException` | Configuration | `definedTwice()` |
| 2604 | `UnknownTypeException` | `SchemaException` | Configuration | `referencedBy()`, `notInSchema()` |
| 2605 | `DuplicateMemberException` | `SchemaException` | Configuration | `of()` |
| 2606 | `EmptyTypeException` | `SchemaException` | Configuration | `of()` |
| 2607 | `NotAnOutputTypeException` | `SchemaException` | Configuration | `at()` |
| 2608 | `NotAnInputTypeException` | `SchemaException` | Configuration | `at()` |
| 2609 | `InvalidUnionMemberException` | `SchemaException` | Configuration | `notAnObject()` |
| 2610 | `InvalidInterfaceException` | `SchemaException` | Configuration | `notAnInterface()` |
| 2611 | `InvalidImplementationException` | `SchemaException` | Configuration | `fieldMissing()`, `fieldTypeMismatch()`, `argumentMissing()`, `argumentTypeMismatch()`, `requiredArgumentAdded()` |
| 2612 | `NestedNonNullException` | `SchemaException` | Configuration | `wrapped()` |
| 2630 | `InvalidDocumentNameException` | `InvalidOperationException` | Protocol | `notAName()` |
| 2631 | `EmptySelectionSetException` | `InvalidOperationException` | Protocol | `ofOperation()`, `ofInlineFragment()`, `ofField()` |
| 2632 | `InvalidLocationException` | `InvalidOperationException` | Configuration | `belowOne()` |
| 2640 | `InvalidInputValueException` | `CoercionException` | Validation | `variableNotProvided()`, `variableInvalid()`, `argumentNotProvided()`, `argumentInvalid()`, `argumentNull()`, `nullForNonNull()`, `notAnEnumLiteral()`, `unexpectedEnumLiteral()`, `notAnInputType()`, `notAnObject()`, `undefinedField()`, `fieldNotProvided()`, `fieldNull()`, `notParsed()`, `notAnInteger()`, `outside32Bits()`, `notAFloat()`, `notAString()`, `notABoolean()`, `notRepresentable()`, `notAnEnumValue()` |
| 2641 | `InvalidOutputValueException` | `CoercionException` | Configuration | `notCompletable()`, `notIterable()`, `notOfObjectType()`, `unresolvedAbstractType()`, `notAnInteger()`, `outside32Bits()`, `notAFloat()`, `notAString()`, `notABoolean()`, `notRepresentable()`, `notAnEnumValue()` |
| 2642 | `NullForNonNullFieldException` | `CoercionException` | Configuration | `nullReturned()` |
| 2650 | `InvalidBatchResultException` | — | Configuration | `notAnArray()` |
| 2680 | `UnsupportedRequestException` | — | Configuration | `notAGraphQLRequest()` |
| 2690 | `InvalidSettingException` | — | Configuration | `maxBatchSizeBelowOne()`, `maxDepthBelowOne()`, `maxFieldsBelowOne()`, `maxValuesBelowOne()`, `maxNameLengthBelowOne()` |

```php
// illustrative — $query, $types and $logger are your application's
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Exception\SchemaException;

try {
    $schema = new Schema(query: $query, types: $types);
} catch (SchemaException $e) {
    $logger->critical($e->getMessage(), ['code' => $e->errorCode->value]);   // [GQL_2604] Type "Usr" referenced by "Query.user" is not defined in the schema.
}

// a custom scalar refuses a value as the built-in ones do
$parser = static fn (mixed $value): \DateTimeImmutable => is_string($value) && ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !== false
    ? $date
    : throw InvalidInputValueException::notRepresentable(value: $value, type: 'Date');   // the client reads: Date cannot represent value: "2026-13-01"
```

## Upgrading from 5.x

6.0.0 gives each failure its own final class (ADR-009). The codes, the
prefix and the block keep their values; the responses of the built-in
scalars, enums and the executor keep their 5.x wording.

| 5.x | 6.0 |
|---|---|
| `SchemaException::invalidName($kind, $name)` | `InvalidTypeSystemNameException::notAName(SchemaElement $element, $name)` |
| `SchemaException::reservedName($kind, $name)` | `ReservedTypeSystemNameException::introspectionPrefix($element, $name)`, `literalEnumValue($name)` |
| `SchemaException::duplicateType($name)` | `DuplicateTypeException::definedTwice($typeName)` |
| `SchemaException::unknownType($name, $where)` | `UnknownTypeException::referencedBy($typeName, $coordinate)`, `notInSchema($typeName)` |
| `SchemaException::duplicateMember($kind, $owner, $name)` | `DuplicateMemberException::of(SchemaElement $element, $owner, $name)` |
| `SchemaException::emptyType($kind, $name)` | `EmptyTypeException::of(SchemaElement $element, $typeName)` |
| `SchemaException::notAnOutputType($where, $type)`, `notAnInputType()` | `NotAnOutputTypeException::at($coordinate, $typeName)`, `NotAnInputTypeException::at()` |
| `SchemaException::invalidUnionMember()`, `invalidInterface()`, `nestedNonNull()` | `InvalidUnionMemberException::notAnObject()`, `InvalidInterfaceException::notAnInterface()`, `NestedNonNullException::wrapped()` |
| `SchemaException::invalidImplementation($type, $interface, $reason)` | `InvalidImplementationException::fieldMissing()`, `fieldTypeMismatch()`, `argumentMissing()`, `argumentTypeMismatch()`, `requiredArgumentAdded()` |
| `InvalidOperationException::invalidName($kind, $name)` | `InvalidDocumentNameException::notAName(DocumentElement $element, $name)` |
| `InvalidOperationException::emptySelectionSet($where)` | `EmptySelectionSetException::ofOperation()`, `ofInlineFragment()`, `ofField($field)` |
| `InvalidOperationException::invalidLocation($line, $column)` | `InvalidLocationException::belowOne($line, $column)` |
| `CoercionException::invalidInput($reason)` | one of the 21 rules of `InvalidInputValueException`; a custom scalar throws `notRepresentable($value, $type)` |
| `CoercionException::invalidOutput($reason)` | one of the 11 rules of `InvalidOutputValueException`; a custom scalar throws `notRepresentable($value, $type)` |
| `CoercionException::nullForNonNull($field)` | `NullForNonNullFieldException::nullReturned($field)` |
| `ExecutionException::invalidBatchResult($type)` | `InvalidBatchResultException::notAnArray($type)` |
| `ConfigurationException::invalidSetting($component, $reason)` | `InvalidSettingException::maxBatchSizeBelowOne($value)`, `maxDepthBelowOne()`, `maxFieldsBelowOne()` |
| `Name::check(string $kind, $name)` | `Name::check(DocumentElement $element, $name)` |
| `Members::index($members, 'type User')` | `Members::index($members, 'User')` |

- `SchemaException`, `InvalidOperationException` and `CoercionException` are
  interfaces now: a `catch` of them keeps working; `new` and their named
  constructors are gone.
- Five codes moved to the family of who fixes them: GQL_2630 and 2631 are
  `Protocol` (the client's document is malformed); GQL_2632, 2641, 2642, 2650
  and 2680 are `Configuration` (the parser, a resolver, a batch function or
  the caller of the normalizer). A handler that mapped the family of a
  failure to an answer answers them differently.
- The messages of the type system name schema coordinates
  (`"Query.user(id:)"`), and a message about the operation document no
  longer quotes the name the client sent.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | GQL 2600–2699 |

## Compatibility

The 89 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). The 11 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

The next release corrects two wrong results:

- It refuses an operation with a merge conflict that a fragment on another object type hid: the first field that applied to the object answered, and the other one was left out. Give one of the two fields an alias.
- An object whose fields are all left out by `@skip` or `@include` is a `stdClass` in `ExecutionResult::$data`, where it was an empty array, so the response has `{}` and not `[]`. Code that reads `$data` as nested arrays meets it only for such a selection.

6.1.0 makes two exceptions:

- For security, it refuses operations that 6.0.2 ran. An operation beyond one of the new [limits](#limits) is answered with `GRAPHQL_VALIDATION_FAILED`, before any resolver runs. It holds at most 5,000 values, names of 256 characters, values nested 512 levels, 32 list and non-null wrappers around a variable type, and twice `maxDepth` inline fragments on one path; and `maxFields` counts its inline fragments as well as its fields. If your operations need more, raise the limit in `ExecutionLimits`, where only the 512 levels and the 32 wrappers are fixed, or send a long list as a variable, which is one value. The change did not wait for 7.0, because until then one request could take the memory of a process ([ADR-011](docs/adr/ADR-011-what-the-limits-count.md)).
- To correct a wrong result, it refuses a null that a variable carries into a list of non-null items: the field fails with `BAD_USER_INPUT` (`InvalidInputValueException`, 2640). 6.0.2 gave that null to the resolver, against the schema. This concerns a nullable variable with a default: a client that wants the default leaves the variable out, and a schema whose resolver takes null declares the items nullable ([ADR-007](docs/adr/ADR-007-validation-limits-and-the-executed-subset.md)).

## Development

The gates run through [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`): `composer check` and `composer security`; CI also runs
`kcode spec:check`, `kcode perf:audit` and `kcode docs:examples:run`.
[CONTRIBUTING.md](CONTRIBUTING.md) explains each gate. The
instruction lanes `graphql-query` and `graphql-input` keep the speed of
execution and of input coercion within 1% of their baseline (§13.4,
[ADR-010](docs/adr/ADR-010-instruction-lanes.md)). Install once the `kcode`
release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then:

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed suite
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # instruction counts of the lanes graphql-query and graphql-input (§13.4; needs Valgrind)
```

## Documentation

- [SPEC-001: KaririCode\GraphQL 6.0](docs/spec/SPEC-001-graphql-architecture.md)
- [Architecture decision records](docs/adr) (12)
- [QD-V4110-COMPLIANCE: kariricode/graphql 6.1.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/graphql](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/graphql](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/graphql 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\GraphQL — Documentation](docs/README.md)

## Security

Limits on depth, size, nesting and the length of names before any resolver; no introspection; resolver
messages masked unless `ClientSafe` or of a family that the caller can act on
([ADR-008](docs/adr/ADR-008-failure-codes-for-client-faults.md)); output errors name the type of a
value, never the value; inputs and names echoed in errors are cut short, and a response lists 100 errors at most; mutations
refused over GET by the normalizer; DataLoader caches scoped to the
instance. See [SECURITY.md](SECURITY.md) for the threat model.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/graphql/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
