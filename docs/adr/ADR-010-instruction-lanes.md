# ADR-010: Instruction Lanes for the Request Path

## Status

Accepted — V6.0.0

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §13.4 (erratum E-078) asks a component on
the request path, whose code an application runs for every request it
serves, to keep its speed with instruction lanes for its hot operations,
whether or not it states a performance number; it names validation and
serialization among them. Every request to a GraphQL endpoint built on this
package is validated, has its variables coerced and its selection set
resolved, completed and serialized by `Executor::execute()`. GraphQL 5.0.0
declared no benchmark. A time check on a shared runner raised false alarms
in 28 to 30% of its decisions and caught a 2% regression in 50 to 70%
(E-078); a count of instructions under Cachegrind decides every case.

## Decision

- Two lanes, declared in `devkit.php` under `performance.benchmarks` and run
  by `composer perf-cachegrind` (`kcode perf:cachegrind`, Valgrind), in the
  `opcache` and `jit` modes, with a tolerance of 1%:
  - `graphql-query` (`tools/quality/lane-query.php`): a pass serves 100
    queries against a blog of 60 users and 120 posts, each built as a parser
    builds its operation model: a feed of 20 posts with their tags, their
    author through a DataLoader made per request, three comments with their
    authors and a fragment behind `@include`, plus five users of a role
    given as an enum variable; each response is encoded to JSON.
  - `graphql-input` (`tools/quality/lane-input.php`): a pass serves 200
    mutations whose input object of seven fields, a nested input object and
    three lists goes through variable coercion; one in ten sends a status the
    enum does not define and is answered with `BAD_USER_INPUT`.
- Each lane checks the totals of what it served (posts, comments, users,
  fragments, created posts, rejected requests) and fails when they differ,
  so a change that skips work cannot pass for a faster one (E-094).
- `tools/quality/devkit-instructions.json` holds the baseline, written by one
  run on PHP 8.4.28 with `opcache.file_update_protection=0` and changed only
  by a reviewed commit; the quality record states the counts.

## Consequences

### Positive

- A change that makes execution or input coercion more than 1% more
  expensive fails the gate; one that makes them cheaper moves the baseline in
  a reviewed commit.
- Two lanes name the part that moved: the resolution and completion of a
  selection set, or the coercion of input.

### Negative

- CI does not run Valgrind: the quality record states the lanes of a local
  run on the PHP build of the baseline.
- The counts are evidence for the package's own speed, not a performance
  claim: the README states no number (§17.4).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| A time check | on a shared machine it raised false alarms and missed real regressions of 2 to 5% (E-078) |
| One lane for queries and mutations | a regression of coercion and one of completion would mix |
| Parse documents in the lane | parsing is not this package's (ADR-001); the lanes build the operation model a parser hands over |

## References

- KaririCode Specification 4.8.1 §13.4; errata E-078, E-094.
- KaririCode Devkit 1.9.0, `perf:cachegrind`.
- ADR-001, ADR-006.
