# ADR-008: A Field Error the Caller Can Act On Keeps Its Category

## Status

Accepted — V4.1.0

## Date

2026-12-12

## Context

ADR-005 masks every field error that is not `ClientSafe`: the client reads
"Internal server error." with `extensions.code = INTERNAL_SERVER_ERROR`.
That keeps internal detail out of responses, but it also masks failures the
caller can act on. A resolver that throws a `NotFound` from the
kariricode/contract families, a rejected credential or an exhausted quota
reaches the client as an internal error, while the same exception answers
404, 401 or 429 over HTTP and `NOT_FOUND`, `UNAUTHENTICATED` or
`RESOURCE_EXHAUSTED` over gRPC.

KaririCode Specification ADR-001 (protocol-agnostic error model) decides
that a failure is classified once, by kariricode/exception, and that each
protocol encodes it; for GraphQL, one entry in `errors[]` whose
`extensions.code` holds the category. The GraphQL specification (October
2021, §7.1.2) reserves `extensions` for implementers and asks services not
to add other entries to an error. kariricode/exception 2.1.0 adds
`Failure`, whose text already follows decision 3 of Specification ADR-001:
a fault of the server never shows its message.

## Decision

- A field error that is not this package's `ClientSafe` is classified with
  `Failure::of()`.
- When its category is a fault the caller can act on (`Validation`,
  `Protocol`, `NotFound`, `Unauthenticated`, `PermissionDenied`,
  `Conflict`, `ResourceExhausted`), the response error carries the
  failure's text as `message` and `extensions` with `code` (the category's
  value, such as `NOT_FOUND`), `reason` (the component's code, when the
  failure keeps one) and `retryAfterSeconds` (when the delay is known).
- Every other error stays masked exactly as ADR-005 says: "Internal server
  error." with `extensions.code = INTERNAL_SERVER_ERROR`.
- `ClientSafe` keeps precedence: its `clientMessage()` and `extensions()`
  are the package's own way to shape an error, and they stay as they are.
- `onError` still receives every field error, as ADR-005 says.

## Consequences

- The same exception means the same thing over GraphQL as over HTTP and
  gRPC; a client can tell a missing post from a broken server.
- Clients that matched `INTERNAL_SERVER_ERROR` for these failures see the
  category instead; the change ships as a fix in 4.1.0.
- The package requires kariricode/exception `^2.1` (and through it
  kariricode/contract `^2.14.1`).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep masking every non-`ClientSafe` error | the same failure keeps a different meaning per protocol, which Specification ADR-001 ends |
| Apollo's codes (`BAD_USER_INPUT`, `FORBIDDEN`) for the categories | Specification ADR-001 puts the category in `extensions.code`; `BAD_USER_INPUT` stays for coercion, written by this package |
| Classify server faults too, with their generic text | ADR-005's masked text is part of this package's contract; changing it brings nothing the client can act on |

## References

- KaririCode Specification ADR-001 (protocol-agnostic error model).
- GraphQL specification, October 2021, §7.1.2 (Errors).
- kariricode/exception ADR-005 (`Category`, `Failure`); kariricode/contract
  ADR-011.
- ADR-005 of this package.
