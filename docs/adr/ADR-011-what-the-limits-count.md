# ADR-011: What the Limits Count

## Status

Accepted — V6.0.3

## Date

2026-12-28

## Context

ADR-007 bounds the nesting of fields and the number of fields. An operation
holds three more things that the package walks recursively and that a client
nests as it likes: inline fragments, argument values (input objects may
refer to themselves) and the list and non-null wrappers of a variable type.
None of them had a limit, and the merge check read the fields of a fragment
again for each fragment around it. ASVS 5.0 V4.3.1 asks for a bound on the
work of an operation, not only on its fields.

The limits must not refuse what ordinary clients send: tools that expand
named fragments (ADR-001) leave one or two inline fragments around a field,
and filters nest a few input objects. The signature of `ExecutionLimits`
stays as it is within 6.x.

### Prior Art

- `json_decode()` reads 512 levels unless told otherwise, so the variables of
  a JSON request already have that bound.
- graphql-armor limits the tokens of a document as well as its depth.

## Decision

- An inline fragment counts as one selection towards `maxFields`.
- One path from the root to a leaf holds at most `2 × maxDepth` inline
  fragments. They still add no field level.
- An argument value, of a field or of a directive, and the default of a
  variable nest at most 512 levels of lists and input objects.
- A variable type has at most 32 list and non-null wrappers.
- `LimitChecker` checks all of them before any other rule. It visits the
  selections with a list of open sets instead of recursion, and opens none
  past a limit, so its own work has the same bound.
- The merge check runs once for each selection set of a field, with the
  fields of its inline fragments. It accepts and refuses the same operations
  as before, and reports a field that conflicts once.

## Consequences

### Positive

- Every recursive walk over an operation has a known depth, and the number of
  selections visited follows from `maxFields`.
- A 6.x application gets the limits without a change of configuration.

### Negative

- An operation whose fields and inline fragments together exceed `maxFields`
  is refused; before, only its fields counted. An application with such an
  operation raises `maxFields`.
- The two fixed limits cannot be configured.
- The width of an argument value (the items of a list) has no limit here: the
  application bounds the size of the request.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Count a field level for each fragment | an operation at `maxDepth` with fragments around its fields would be refused |
| Leave the nesting of fragments to `maxFields` | the recursion would grow with a limit that applications raise for wide operations |
| New parameters of `ExecutionLimits` | a new public setting belongs to a minor release; one can be added when an application needs it |
| Derive the value and type limits from `maxDepth` | a flat API with `maxDepth` 2 may still take a filter five levels deep |

## References

- OWASP ASVS 5.0 V4.3.1.
- ADR-001, ADR-007.
