# ADR-007: Validation, Limits, and What 4.0 Executes

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

The tarball validated nothing: an unknown field became an error at run
time, a missing required argument reached the resolver as an absent
key, and the depth limit applied only while resolved values were
non-null. Its ADR-001 assigned validation to the parser, which cannot do
it: validation needs the schema.

An API that executes client-written queries must bound the work a query
can cause before running it, and must not expose its schema to anyone
who asks.

The full GraphQL specification also covers subscriptions (event
streams), introspection, named fragments with their own validation,
custom directives, interfaces implementing interfaces and the complete
field-merging algorithm. Not all of it is needed to serve queries and
mutations safely.

### Prior Art

- GraphQL October 2021 §5 (validation) and §6.1 (a request is validated
  before execution).
- OWASP ASVS 5.0 V4.3.1 (depth, amount or cost limiting) and V4.3.2
  (introspection disabled in production unless the API is public).
- graphql-armor: max depth, max aliases, cost limits.

## Decision

- `ExecutionLimits` bounds nesting depth (default 15) and the number of
  field selections (default 1000), counted in the document. The check
  runs before every other rule and stops descending once a limit is
  passed, so its own cost is bounded.
- `OperationValidator` then checks the rules execution relies on:
  fields exist on their parent types (`__typename` everywhere), known and
  required arguments, literal values against input types, leaf and
  composite selections, inline fragment conditions on composite types
  that can overlap the parent, `@skip` and `@include` (once each, with
  their Boolean `if`), field merging for one response key (same field,
  same arguments, unless the parents are different object types),
  unique variables of input types with constant valid defaults, every
  variable used defined and every one defined used, and each usage
  allowed (§5.8.5).
- Every error comes back at once, with `GRAPHQL_VALIDATION_FAILED`; an
  invalid request has no `data`.
- Not executed in 4.0, each rejected by validation rather than ignored:
  subscriptions; introspection (`__schema`, `__type`); directives other
  than `@skip` and `@include`. Not modelled: named fragments (a parser
  expands them, ADR-001) and interfaces implementing interfaces. Field
  merging does not compare the sub-selections or response shapes of
  merged fields.

## Consequences

### Positive

- A query that would make the server walk an unbounded tree, or ask for
  the schema, fails before any resolver runs.
- Resolvers receive arguments that are present, typed and defaulted.

### Negative

- Clients that rely on introspection (GraphiQL, code generators) need a
  schema file from the application.
- Two merged fields with different sub-selection shapes are executed
  with the first one's arguments; the specification would reject some of
  these operations.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Leave validation to the parser | it does not know the schema |
| Ignore unknown directives | a client could believe `@cached` or `@auth` took effect |
| A cost analysis per field | needs a cost per field from the application; depth and size bound the common abuse with no configuration |
| Offer introspection behind a flag | a flag left on exposes the schema; a later release can add it with its own ADR |

## References

- GraphQL October 2021 §5 and §6.1: https://spec.graphql.org/October2021/#sec-Validation
- OWASP ASVS 5.0 V4.3.1, V4.3.2.
- ADR-001, ADR-005.

## Amendment — 6.1.0 (2026-12-28)

A nullable variable with a default may stand where the type is non-null
(§5.8.5), and a request can still send null for it. In a non-null argument or
input field such a null already failed; as an item of a list of non-null items,
6.0.2 gave it to the resolver. Since 6.1.0 the field fails there too, with
`BAD_USER_INPUT` (`InvalidInputValueException`, GQL_2640), as the GraphQL
specification asks.

This narrows what 6.x accepts, which KaririCode Specification 4.11.0 §32.3 does
not allow within a major version. It is therefore an exception of this package,
to correct a wrong result, and the README names it under *Compatibility*. It
does not wait for 7.0, because until then a resolver could receive a null that
its schema rules out. A client that wants the default leaves the variable out,
and a schema whose resolver takes null declares the items nullable.
