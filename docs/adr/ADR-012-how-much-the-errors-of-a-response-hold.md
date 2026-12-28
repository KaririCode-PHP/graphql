# ADR-012: How Much the Errors of a Response Hold

## Status

Accepted — V6.1.0

## Date

2026-12-28

## Context

An error message quotes names that the client chose: fields, aliases,
arguments, variables, types, directives, enum values and input fields. A
printed value was cut at 64 characters, a name was not, and neither was the
number of members of a printed list. A parser that expands named fragments
(ADR-001) gives one part of a document to many fields, and each of them
reported it. The size of the errors was therefore not bound by the size of the
request, although the limits of ADR-007 and ADR-011 were met.

### Prior Art

- graphql-js stops validation after 100 errors and adds one that says so.
- `ValuePrinter` already cut strings at 64 characters.

## Decision

- A message of the library cuts each name at 64 characters and ends at 1024.
  `ErrorText::message()` does it on the finished text, in
  `GraphQLError::validation()`, `GraphQLError::badInput()` and
  `InvalidInputValueException`, so a class that builds a message has nothing
  to remember.
- A list or map in a message takes no further member after 256 bytes.
- The `path` of a field error, in the response and in `onError`, cuts each
  response key at 64 characters. `ResolveInfo::$path` and the keys of `data`
  stay whole.
- "…" marks each cut. It is not part of a GraphQL name, so a cut name is never
  mistaken for another one.
- A response lists its first 100 errors. When there are more, one last entry
  says so, with the `extensions.code` of the first error left out. `ErrorList`
  keeps the count for validation, variables and execution alike.
- `onError` still receives every field error.

## Consequences

### Positive

- The errors that the library writes have a fixed upper size, whatever the
  request holds.
- Codes, and messages whose names have up to 64 characters, do not change.

### Negative

- A field that is null because of an error may have no entry of its own when
  more than 100 fields or items fail.
- A client that finds a field by the `path` of its error must use aliases of up
  to 64 characters.
- The message of a custom scalar's `ClientSafe` exception is cut in the same
  way when it is part of a message about an argument or a variable. The
  messages that resolvers throw stay as the application wrote them.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Cut each name where a message uses it | about 25 places, and a new one can forget it |
| Rely on the limit for names alone (ADR-011) | an application may raise it, the keys of a variable are not names of the operation, and many short names add up too |
| A public setting for the number of errors | nobody asked for one; it can be added later |

## References

- OWASP ASVS 5.0 V4.3.1.
- GraphQL October 2021 §7.1.2 (errors).
- ADR-001, ADR-005, ADR-007, ADR-011.
