# ADR-005: Field Errors Are Masked Unless ClientSafe, and Always Reported

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

A resolver fails for reasons a client should see (a post that does not
exist, input a business rule rejects) and for reasons it must not see
(a SQL error with table names, a path, a token in an exception message).
The tarball put every exception message into the response
(`GraphQLError::fromException()`), so `SQLSTATE[42S02]: table
users_secret is missing` reached the client. It also kept no record of
the failure on the server: the exception was dropped after its message
was copied.

Value completion fails too: a resolver returns a string for an `Int`
field, or null for a non-null one. Echoing the value in the message, as
some engines do, can leak data the client did not select.

### Prior Art

- OWASP ASVS 5.0 V16.5.1: return a generic message to the consumer.
- Apollo Server: `INTERNAL_SERVER_ERROR` for unmasked errors; error
  masking in GraphQL Yoga; graphql-js `maskedErrors` patterns.
- kariricode/logging ADR-002: failures go to a callback, never to the
  caller.

## Decision

- An exception that implements `Contract\ClientSafe` produces a response
  error with its `clientMessage()` and `extensions()`. Every other
  throwable produces "Internal server error." with
  `extensions.code = INTERNAL_SERVER_ERROR`.
- `CoercionException` is ClientSafe: its reasons are written by the
  package. Output coercion messages name the type of a value
  ("String cannot represent a value of type array."), never the value;
  input messages quote what the client sent, cut at 64 characters and
  three levels of nesting.
- Every field error, ClientSafe or not, reaches the executor's
  `onError(Throwable, list<string|int> $path)` before the response is
  built; a callback that throws is ignored.
- A failed field becomes null with one error at its path; a failed
  non-null field passes the null to its nearest nullable parent
  (§6.4.4), without adding errors.
- `execute()` never throws.

## Consequences

### Positive

- No internal detail leaves the server by accident; the application
  chooses what clients see, per exception class.
- The server keeps the full exception, with the response path, for
  logging and alerts.

### Negative

- A developer sees "Internal server error." in the response and must
  look at what `onError` received.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Send every message, as the tarball did | leaks internal detail (CWE-209) |
| A debug flag that unmasks messages | a flag left on in production undoes the control; `onError` gives the same information to the server |
| Mask everything, ClientSafe included | clients could not tell "not found" from a crash |

## References

- OWASP ASVS 5.0 V16.5.1; CWE-209.
- GraphQL October 2021 §6.4.4 (handling field errors) and §7.1.2 (errors).
- ADR-004.

## Amendment — 6.0.0 (2026-12-18)

`CoercionException` is now the interface of three final classes (ADR-009),
each `ClientSafe`. The client message of an input failure keeps the
graphql-js wording and prints the value the client sent; its `getMessage()`
states the rule without the value, which stays in `$value` (E-047), so the
logs `onError` feeds keep no input of a client. Output failures name the
type of a value, never the value, in both messages.
