# ADR-009: One Final Class per Failure

## Status

Accepted — V6.0.0

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a `final` class on
the base of its family; its private constructor fixes the code; each public
static named constructor states one rule and takes no text from its caller;
what a handler needs is typed data. The family follows who can fix the
failure: a request that is malformed is `Protocol`, input that breaks a rule
is `Validation`, a definition, a setting or a call that breaks the
component's API is `Configuration`, a dependency that failed is `Runtime`
(E-075, E-076).

GraphQL 5.0.0 kept six classes (ADR-004) for 21 codes. `SchemaException`
carried 12 codes, `InvalidOperationException` 3 and `CoercionException` 3,
and every caller wrote part of the message: `invalidName('type', $name)`,
`unknownType($name, 'field Query.user')`,
`invalidImplementation($type, $interface, 'field id is missing')`,
`CoercionException::invalidInput($reason)`. A rule had as many wordings as
call sites, and a handler could not tell two failures of one code apart
without reading text. The families mixed who fixes the failure:
`InvalidOperationException` was `Validation` both for a name the client's
document got wrong and for a source location the parser computed;
`ExecutionException` was `Runtime` for a batch function the application
wrote wrong; `UnsupportedRequestException` was `Validation` for a caller that
skipped `canNormalize()`; `CoercionException` was `Validation` for a value a
resolver returned. The client message of a coercion failure was also its
`getMessage()`, so an input value the client sent reached the logs (E-047).

### Prior Art

- kariricode/http ADR-009 and kariricode/console ADR-019: the same move in
  the request-path packages of the ecosystem.
- graphql-js: the wording of coercion errors that GraphQL clients and tools
  expect ("Variable "$id" got invalid value 1.5; Int cannot represent
  non-integer value: 1.5").

## Decision

- **One final class per code.** Each `GqlCode` case has its own final class
  whose private constructor fixes the code, built only by its named
  constructors: 21 classes and 61 named constructors (the README lists the
  classes). The code table, the block and the prefix keep their values.
- **The 5.x group names become interfaces.** `SchemaException`
  (GQL_2601–2612), `InvalidOperationException` (GQL_2630–2632) and
  `CoercionException` (GQL_2640–2642, extends `ClientSafe`) are interfaces
  that the final classes of their block implement, so a `catch` of a 5.x
  name keeps working and each final class stays one level above its
  kariricode/exception base (§18). A class with one code is named after its
  failure: `ExecutionException` becomes `InvalidBatchResultException`,
  `ConfigurationException` becomes `InvalidSettingException`;
  `UnsupportedRequestException` keeps its name.
- **No text from callers.** The kind of an element is an enum
  (`SchemaElement`, `DocumentElement`); a place in the schema is a schema
  coordinate (`User.posts(first:)`); a rule that took a reason is split into
  one named constructor per rule: `invalidImplementation()` into five,
  `emptySelectionSet()` into three, `invalidSetting()` into three,
  `CoercionException::invalidInput()` into the 21 rules of
  `InvalidInputValueException` and `invalidOutput()` into the 11 of
  `InvalidOutputValueException`. A variable or argument whose value is
  refused keeps the failure about the value as its previous exception.
- **Families by who fixes the failure.**
  - `Protocol`: a name or an empty selection set of the operation document
    (GQL_2630, 2631). The client sent the document; GraphQL over HTTP asks a
    server that answers with `application/graphql-response+json` for 400 on
    a document that fails to parse.
  - `Validation`: an input value of the request that its type refuses
    (GQL_2640), `extensions.code` `BAD_USER_INPUT`.
  - `Configuration`: the type system (GQL_2601–2612); a source location
    before line 1, which the parser computes (GQL_2632); a value a resolver
    returned or a null for a non-null field (GQL_2641, 2642), which keep
    `INTERNAL_SERVER_ERROR`; a batch function that returned no array
    (GQL_2650); a request `normalize()` was given without `canNormalize()`
    (GQL_2680); a setting (GQL_2690).
- **Messages state the rule.** `getMessage()` words the rule with the names
  the schema defines. A value the client sent — a name in its document, an
  input value — is typed data (`$name`, `$value`, `$variable`, `$path`),
  never text of `getMessage()` (E-047). The client message of a coercion
  failure keeps the graphql-js wording with the printed value and goes only
  to the client that sent it.
- **Custom scalars** throw `InvalidInputValueException::notRepresentable()`
  from their parser and `InvalidOutputValueException::notRepresentable()`
  from their serializer, or an exception of their own that is `ClientSafe`.

## Consequences

### Positive

- One rule has one wording, written once in its class; a handler reads the
  class and its typed data instead of parsing a message.
- A malformed document answers as a malformed request, and a resolver bug no
  longer reports itself as the client's fault.
- Logs keep no input value of a client; the client still reads what it sent.

### Negative

- A major release: the six classes, their named constructors, the families of
  five codes, `Name::check()` (it takes a `DocumentElement`) and
  `Members::index()` (it takes the type name) change, and the messages of the
  type system name schema coordinates. A custom scalar that called
  `CoercionException::invalidInput()` or `invalidOutput()` throws
  `notRepresentable()` instead. Response messages of the built-in scalars,
  enums and the executor keep their 5.x wording.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the groups with several codes | §8.4 gives each code its class; a handler had to read the code to tell the failures of `SchemaException` apart |
| Keep a reason parameter for coercion | E-074: every call site wrote its own wording; the rules are finite and now each has its named constructor |
| Abstract bases with the 5.x names, as kariricode/http does | http keeps the SPL types PSR-7 asks for; GraphQL has no such contract, and interfaces keep each class one level above its base |
| Keep `Validation` for a value a resolver returned | the client cannot fix it; the application's resolver or schema can |

## References

- KaririCode Specification 4.8.1 §8.4, §18; errata E-047, E-073 to E-076.
- GraphQL October 2021 §3.5, §3.10, §6.1.2, §6.4.1, §6.4.3, §6.4.4, §7.1.2.
- GraphQL specification, draft, Schema Coordinates (RFC #794, accepted): https://spec.graphql.org/draft/#sec-Schema-Coordinates
- GraphQL over HTTP, draft (status codes of `application/graphql-response+json`): https://graphql.github.io/graphql-over-http/draft/
- ADR-004, ADR-005.
