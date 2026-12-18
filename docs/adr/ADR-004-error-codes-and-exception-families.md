# ADR-004: Error Codes GQL 2600–2699 on the Exception Families

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

The tarball threw `GraphQLException extends \RuntimeException` and a
subclass `ExecutionException`, without codes; most of their factories
were never called (schema validation, variable errors), and the
executor caught every throwable and sent its message to the client.

KaririCode Specification V4.3.3 §8.4 identifies a failure by its
kariricode/contract family plus a code from the component's block.
kariricode/exception's CODE-BLOCKS.md already records 2600–2699 under
the prefix GQL for this package ("claimed, 4.0.0 import").

GraphQL also has errors of its own: the entries of a response's
`errors` list. Those are data for the client, not exceptions for the
application (ADR-005).

### Prior Art

- kariricode/exception 2.0.2: the family bases, `ErrorCode`,
  `CarriesErrorCode`, `quote()`, CODE-BLOCKS.md.
- kariricode/sse ADR-003 and kariricode/logging ADR-004: a code table, a
  marker interface, exceptions by named constructors only.

## Decision

- `GqlCode` is the code table (backed enum, E-003), laid out by area:
  2600–2629 the type system, 2630–2639 the operation model, 2640–2649
  coercion, 2650–2659 execution, 2680–2689 the router normalizer,
  2690–2699 settings.
- `GraphQLException` is the marker interface every exception
  implements, with `$errorCode`.
- Families: `SchemaException` (Configuration) for a type system GraphQL
  does not allow, thrown while types and the schema are built;
  `InvalidOperationException` (Validation) for operation values no
  document can produce; `CoercionException` (Validation, ClientSafe) for
  values a type rejects, thrown by the built-in scalars and enums and
  available to custom scalars; `ExecutionException` (Runtime) for
  application code breaking an executor contract (a batch function that
  returns no array); `UnsupportedRequestException` (Validation) for the
  normalizer; `ConfigurationException` (Configuration) for settings.
- Execution does not throw at the caller: validation, coercion and
  field failures become response errors with an `extensions.code`
  (`GRAPHQL_VALIDATION_FAILED`, `BAD_USER_INPUT`,
  `INTERNAL_SERVER_ERROR`), and exceptions inside execution are field
  errors.
- Messages quote names with `quote()`; a coercion message describes the
  type, and quotes only input the client sent.

## Consequences

### Positive

- A message starting `[GQL_2604]` names this package and one failure;
  `catch (GraphQLException)` covers the package.
- Schema errors fail at boot, not on the first request.

### Negative

- The code table is API: a code is never renumbered or reused
  (registry rule 4).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Throw from `execute()` for invalid requests | a client's mistake would become a server exception; GraphQL answers with errors |
| One exception class for everything | the family tells the caller whether to fix configuration or input |
| Reuse the response error codes as exception codes | they are client-facing strings, not ecosystem codes |

## References

- kariricode/exception CODE-BLOCKS.md: https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
- KaririCode Specification V4.3.3 §8.4; ARFA 1.3 E-003, P5.
- GraphQL October 2021 §7.1.2 (errors).
- ADR-005.

## Amendment — 6.0.0 (2026-12-18)

ADR-009 replaces the six classes of this record with one final class per
code. `SchemaException`, `InvalidOperationException` and `CoercionException`
become the interfaces of their blocks, `ExecutionException` and
`ConfigurationException` become `InvalidBatchResultException` and
`InvalidSettingException`, and five codes move to the family of who fixes
them: a name or an empty selection set of the document is `Protocol`; a
source location, a resolved value, a null for a non-null field, a batch
function and a request the normalizer did not claim are `Configuration`.
The block, the prefix and every code keep their values.
