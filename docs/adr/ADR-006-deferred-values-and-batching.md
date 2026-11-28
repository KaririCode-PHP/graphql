# ADR-006: Deferred Values on a Per-Execution Queue; DataLoader Batches per Level

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

A list of posts with their authors resolves `author` once per post. With
one query per call, N posts cost N + 1 queries. The DataLoader pattern
collects the keys a level of the tree asks for and fetches them in one
call, which needs the executor to resolve every field of a level before
any of their values is needed.

The tarball's DataLoader had `load()` (queue a key), `dispatch()` (fetch
the queue) and `loadAndGet()`, which queued and dispatched one key at a
time: no batching happened during execution, and keys whose value was
null were fetched again. The executor knew nothing of deferred values.

PHP has no event loop in the request path; promise libraries that keep a
global queue are static mutable state, which Spec V4.3.3 forbids.

### Prior Art

- graphql/dataloader (JavaScript): `load()` returns a promise, the batch
  runs on the next tick.
- webonyx/graphql-php `Deferred` and `SyncPromise` (a static queue).
- GraphQL October 2021 §6.3.1: fields of a query may resolve in any
  order; mutations serially (§6.2.2).

## Decision

- A resolver may return `Execution\Deferred`, a thunk. The executor
  queues it in a queue owned by that execution and runs it after the
  synchronous pass of the current level; its result may be a value,
  another Deferred or a throwable.
- Internally, values that wait are `Pending` (a small synchronous
  promise: `then`, adoption, `all`) whose reactions run as queue jobs,
  so chains stay off the call stack. Completion of objects and lists
  becomes `Pending` only when a member is.
- `DataLoader::load()` queues a key and returns a Deferred; the first
  Deferred of a loader to run fetches every queued key in one call (in
  chunks of `maxBatchSize`, default 100). The batch function returns an
  array keyed by the requested keys; a missing key loads null, a
  throwable value fails that key, a non-array result fails the batch
  (`ExecutionException`, masked by ADR-005). Results and failures are
  cached per loader until `clear()` or `clearAll()`.
- Mutations: each root field starts after the previous one, Deferred
  values included, is complete.
- Loaders belong to a request: the application creates them per
  request, usually in the context.

## Consequences

### Positive

- `posts { author { name } }` loads all authors in one batch, and each
  further level in one more; the integration suite measures it.
- No static state: concurrent executions in one process (workers,
  fibers) keep their queues apart.

### Negative

- Batching needs resolvers written for it (returning `load()`); a
  resolver that fetches directly still costs one call per value.
- The queue is synchronous: Deferred values batch I/O but do not run it
  in parallel.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| A promise library (guzzle/promises, react/promise) | a runtime dependency, and a global queue in the common ones |
| Breadth-first execution without promises | non-null propagation and serial mutations get harder to keep right than with composition |
| Keep `loadAndGet()` | it never batches |

## References

- graphql/dataloader: https://github.com/graphql/dataloader
- GraphQL October 2021 §6.2.2 (mutations) and §6.3.1 (executing selection sets).
- KaririCode Specification V4.3.3 (no static mutable state); ARFA 1.3 P2.
- ADR-005.
