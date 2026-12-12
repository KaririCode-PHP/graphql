# ADR-001: Execution over a Typed Operation Model

## Status

Accepted — V4.0.0 (revises the tarball's ADR-001 of 2026-03-03)

## Date

2026-11-28

## Context

GraphQL execution has two phases: parsing (document text to syntax) and
execution (syntax to data). The tarball kept them apart, which stays
right: the KaririCode ecosystem has a parser package, and alternative
parsers or pre-parsed (persisted) queries should not need the engine to
change. But its boundary was an implicit array format:

```php
use KaririCode\GraphQL\Enum\OperationType;

$executor->execute(OperationType::Query, ['user' => ['__args' => ['id' => 1], 'name' => true]]);
```

That format could not express aliases, inline fragments, directives,
variables inside arguments or enum literals; `__args` collided with a
field of that name; and the executor misread it: a field with `__args`
skipped its sub-selection and returned the whole resolved value, and a
field of a list type completed its sub-selection against the list. Its
ADR listed the risk ("the selection array format is an implicit
contract — no formal AST type validates it").

The default resolver also called `get<Field>()` methods on objects, so a
schema could reach any public getter by naming a field after it.

### Prior Art

- graphql-js and webonyx/graphql-php: `parse()` produces a document AST;
  `execute()` runs one operation of it.
- GraphQL October 2021 §2: operations, selection sets, fields, arguments,
  fragments, values, variables, directives.

## Decision

- The engine executes a `Language\Operation`: its kind, its selection set,
  its variable definitions and its name. Selections are `Field` (name,
  alias, arguments, sub-selections, directives, optional `Location`) and
  `InlineFragment` (selections, optional type condition, directives).
  Argument values are PHP literals plus `Variable` and `EnumLiteral`.
- The model holds one operation. A parser chooses the operation the
  request names and expands each named fragment spread into an inline
  fragment with the fragment's type condition, which CollectFields
  executes the same way (§6.3.2).
- The value objects check what syntax guarantees (names, non-empty
  selection sets, locations) and throw `InvalidOperationException`; the
  schema-dependent rules belong to validation (ADR-007).
- Fields without a resolver read the key of their name from an array or
  `ArrayAccess` source, or the public property of their name from an
  object. No method is called on the application's behalf.
- Types may be given as instances or referenced by name, so recursive
  and mutually recursive types need no closures; the schema resolves
  names when it is built.

## Consequences

### Positive

- Every construct of an executable document except named fragments has a
  type the executor and static analysis understand; aliases, fragments,
  directives and variables work.
- Tests and persisted queries build operations without a parser.
- A field name in a query can only reach data, never behaviour.

### Negative

- Applications need a parser that produces the model; the package does
  not parse text.
- Objects whose data sits behind accessor methods need resolvers.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the array format, documented | it cannot express aliases, fragments or variables without inventing a second syntax |
| Parse text in this package | couples the engine to one parser and duplicates kariricode/parser |
| A full AST with named fragments and documents | named fragments add document-level validation (cycles, unused fragments) for no execution difference |
| Call `get<Field>()` methods by default | a field name would choose a method to call |

## References

- GraphQL October 2021 §2 (language) and §6.3.2 (CollectFields): https://spec.graphql.org/October2021/
- ARFA 1.3 P4 (protocol agnosticism).
- ADR-002, ADR-007.
