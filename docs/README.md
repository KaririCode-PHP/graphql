# KaririCode\GraphQL — Documentation

How `kariricode/graphql` executes an operation, and where each of its decisions,
its specification and its quality records are written down.

## Architecture

```text
client ─► parser (not in this package) ─► Operation
                                              │
Executor::execute(operation, variables, root, context)
  ├── LimitChecker            depth, selections, values, names ┐
  ├── SelectionValidator      fields, arguments, fragments,    ├─► errors, no data
  │   ValueValidator          directives, merging, variables   │
  ├── ValueCoercer            variables                       ─┘
  └── Run
        ├── FieldCollector    @skip, @include, fragment conditions
        ├── FieldArguments    arguments, coerced once per execution
        ├── resolvers         closure, Resolver, default (array, ArrayAccess, public property)
        ├── completion        non-null, lists, leaves, objects, abstract types
        └── Queue / Pending   Deferred values, DataLoader batches
              │
              └─► ExecutionResult: data + errors (masked unless ClientSafe) ─► onError(Throwable, path)

kariricode/router ◄── GraphQLNormalizer: GRAPHQL_QUERY | GRAPHQL_MUTATION (POST only) | GRAPHQL_SUBSCRIPTION
```

## Index

| Document | Subject |
|---|---|
| [ADR-001](adr/ADR-001-parser-agnostic-execution.md) | Execution over a typed operation model |
| [ADR-002](adr/ADR-002-router-integration.md) | Router integration over PSR-7 requests carrying an operation |
| [ADR-003](adr/ADR-003-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit |
| [ADR-004](adr/ADR-004-error-codes-and-exception-families.md) | Error codes GQL 2600–2699 on the exception families |
| [ADR-005](adr/ADR-005-masked-resolver-errors.md) | Field errors masked unless ClientSafe, always reported |
| [ADR-006](adr/ADR-006-deferred-values-and-batching.md) | Deferred values on a per-execution queue; DataLoader batches |
| [ADR-007](adr/ADR-007-validation-limits-and-the-executed-subset.md) | Validation, limits and what 4.0 executes |
| [ADR-008](adr/ADR-008-failure-codes-for-client-faults.md) | A field error the caller can act on keeps its category |
| [ADR-009](adr/ADR-009-one-class-per-failure.md) | One final class per failure; families by who fixes it |
| [ADR-010](adr/ADR-010-instruction-lanes.md) | Instruction lanes for execution and input coercion |
| [ADR-011](adr/ADR-011-what-the-limits-count.md) | What the limits count: fragments, values, variable types and names; arguments coerced once |
| [ADR-012](adr/ADR-012-how-much-the-errors-of-a-response-hold.md) | How much the errors of a response hold: names, messages, number |
| [SPEC-001](spec/SPEC-001-graphql-architecture.md) | Component specification |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 6.1.0 against Specification 4.11.0 |
| [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md) | Measured gate results against Specification 4.8.1 |
| [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md) | Quality record of 5.0.0 against Specification 4.6.0 |
| [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md) | Quality record against Spec V4.3.3 |
