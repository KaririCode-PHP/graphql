# ADR-011: What the Limits Count

## Status

Accepted — V6.1.0

## Date

2026-12-28

## Context

ADR-007 bounds the nesting of fields and the number of fields. An operation
holds three more things that the package walks recursively and that a client
nests as it likes: inline fragments, argument values (input objects may
refer to themselves) and the list and non-null wrappers of a variable type.
None of them had a limit, and the merge check read the fields of a fragment
again for each fragment around it. The number of values had no limit either: a
parser that expands named fragments (ADR-001) may give one argument value to
many fields, and validation and execution read it again for each of them.
Execution also coerced the arguments of a field for each object that holds it,
although they depend on the document and the variables only, and the response
repeats the alias or the name of a field in every object, whatever its length.
ASVS
5.0 V4.3.1 asks for a bound on the work of an operation, not only on its fields.

The limits must not refuse what ordinary clients send: tools that expand
named fragments (ADR-001) leave one or two inline fragments around a field,
and filters nest a few input objects. `ExecutionLimits` may gain an optional
parameter in a minor release; its existing parameters stay as they are.

### Prior Art

- `json_decode()` reads 512 levels unless told otherwise, so the variables of
  a JSON request already have that bound.
- graphql-armor limits the tokens of a document as well as its depth.
- The GraphQL specification sets no length for a name.

## Decision

- An inline fragment counts as one selection towards `maxFields`.
- One path from the root to a leaf holds at most `2 × maxDepth` inline
  fragments. They still add no field level.
- An argument value, of a field or of a directive, and the default of a
  variable nest at most 512 levels of lists and input objects.
- A variable type has at most 32 list and non-null wrappers.
- `ExecutionLimits::$maxValues`, 5,000 by default, bounds the values of an
  operation: each argument, each member of a list or input object at any depth,
  each directive, and each default of a variable. A value counts again for each
  field that uses it. A variable given as an argument is one value, and what it
  holds does not count: it is coerced once.
- `Run` coerces the arguments of a field once per execution, for each pair of
  field node and field definition, and gives every resolver the same values
  (`FieldArguments`). A coercion that fails is kept too: each object reports the
  same error at its own path.
- When a scalar built an object other than an enum case, or a resource, the
  arguments are coerced again for each object, so that no resolver receives
  one that another may have changed (`LiteralCoercer`). The values of the
  variables, the values of an enum type and the defaults of the schema do not
  matter here: resolvers have always shared them.
- The default of `maxValues` bounds that remaining case: 5,000 dates in a field
  under a list of 100 items are built 500,000 times.
- `ExecutionLimits::$maxNameLength`, 256 characters by default, bounds each name
  in an operation: fields, aliases, arguments, input fields, variables, types,
  directives and enum values. The error names the first one.
- `LimitChecker` checks all of them before any other rule. It visits the
  selections with a list of open sets instead of recursion, opens none past a
  limit, and stops counting values at theirs, so its own work has the same
  bound.
- The merge check runs once for each selection set of a field, with the
  fields of its inline fragments. It accepts and refuses the same operations
  as before, and reports a field that conflicts once.

## Consequences

### Positive

- Every recursive walk over an operation has a known depth, and the work of
  validation follows from `maxFields` and `maxValues`.
- The work of coercing arguments no longer grows with the lists that resolvers
  return, except for scalars that build objects.
- The keys of one object of the response have a bounded size.
- A 6.x application gets the limits without a change of configuration.

### Negative

- An operation whose fields and inline fragments together exceed `maxFields`
  is refused; before, only its fields counted. An application with such an
  operation raises `maxFields`.
- The two fixed limits cannot be configured.
- An operation with more than 5,000 values is refused. An application that
  sends such lists in the document moves them to variables, or raises
  `maxValues`.
- An operation with a name longer than 256 characters is refused. An
  application that generates such aliases raises `maxNameLength`.
- `onError` may receive the same exception object for several paths, when the
  arguments of one field fail for each object of a list.
- A custom scalar that answers differently each time, against the contract of
  `LeafType`, gives all the objects its first answer.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Count a field level for each fragment | an operation at `maxDepth` with fragments around its fields would be refused |
| Leave the nesting of fragments to `maxFields` | the recursion would grow with a limit that applications raise for wide operations |
| New parameters of `ExecutionLimits` for the nesting limits | nothing legitimate comes near them; one can be added when an application needs it |
| Validate a shared value once for each type | PHP arrays have no identity to recognise one by, and a value that holds a variable must be read at each place |
| Count values by `maxFields` | a wide list is common where a thousand fields are not |
| Derive the value and type limits from `maxDepth` | a flat API with `maxDepth` 2 may still take a filter five levels deep |
| Share the objects that scalars build | a resolver that changes one would change what the next item reads |
| Clone those objects | a shallow clone still shares what they hold, and some objects cannot be cloned |
| Look for objects in the coerced arguments | it reads the values of a large variable again for each field; what a scalar returns is checked as it is built |
| Limit the total length of the response keys | it needs the size of the resolvers' lists to mean anything, and a limit on each name with `maxFields` gives the same bound for one object |

## References

- OWASP ASVS 5.0 V4.3.1.
- ADR-001, ADR-007.

## Amendment — 6.1.0 (2026-12-28)

These limits narrow what `Executor::execute()` accepts: 6.0.2 ran an operation
beyond one of them, and 6.1.0 answers it with `GRAPHQL_VALIDATION_FAILED` and no
data. KaririCode Specification 4.11.0 §32.3 does not allow that within a major
version, and makes no exception for security. It is therefore an exception of
this package, and the README names it under *Compatibility*. It does not wait
for 7.0, because until then one request could take the memory of a process. An
application whose operations need more raises `maxFields`, `maxDepth`,
`maxValues` or `maxNameLength`; the 512 levels of a value and the 32 wrappers of
a type are fixed.
