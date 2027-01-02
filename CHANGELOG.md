# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [6.1.1] — 2027-01-02

### Fixed

- The default resolver reads only the property of the field. It read every public property
  of the object, so the `get` hooks of fields that nobody asked for ran too, and when one of them
  threw, all the fields of the object were null.
- A `Deferred` of `DataLoader` loads its key again when `clear()` or `clearAll()` removed it after
  `load()`. It gave null.
- Checking which fields merge no longer compares those of two different object types, which never
  apply to the same value. The time grew with the number of types: 847 ms for an operation of 9 KB over
  400 of them.

### Changed

- An object whose fields are all left out by `@skip` or `@include` is a `stdClass` in
  `ExecutionResult::$data`, and the response of `toResponse()` has `{}` for it, for the
  data as a whole too. Before, both were an empty array, which `json_encode()` writes as
  `[]`. An empty list stays `[]`.
- An operation with two fields of one response key that differ is refused when a fragment
  on another object type holds the key first. Before, the conflict was not found, and the
  first field that applied to the object answered.

### Documentation

- The README, under *Compatibility*, ADR-007 and ADR-011 name what 6.1.0 refuses and 6.0.2
  accepted as exceptions to the compatibility promise: an operation beyond the new limits, and a
  null that a variable carries into a list of non-null items.
- SPEC-001 calls ARFA level 1 by its name in the standard, Core.
- SECURITY.md says why each runtime dependency is needed, and that each release is a signed tag.

## [6.1.0] — 2026-12-28

### Security

- The limits cover every part of an operation that is walked recursively (ASVS V4.3.1): an inline
  fragment counts towards `maxFields`; one path holds at most twice `maxDepth` inline fragments; an
  argument value nests at most 512 levels and a variable type has at most 32 list and non-null
  wrappers, two limits that are fixed (ADR-011). An application with an operation whose fields and inline
  fragments together exceed `maxFields` raises that limit.
- `ExecutionLimits` takes an optional `maxValues`, 5,000 by default: the values that the arguments,
  directives and variable defaults of an operation may hold, counted at each field that uses them
  (ASVS V4.3.1, ADR-011). A variable is one value, whatever it holds: an application that writes longer
  lists in its operations sends them as variables, or raises the limit.
- `ExecutionLimits` takes an optional `maxNameLength`, 256 by default: an operation with a longer
  alias, field, argument, variable, type, directive or enum name is refused (ADR-011). The names in use
  are far shorter; an application that generates longer ones raises it.
- The arguments of a field are coerced once per execution instead of once for each object that holds
  the field. A custom scalar that builds an object is still asked for each one (ADR-011).
- Field merging is checked once per selection set of a field, and a conflict inside an inline fragment
  is reported once.
- The errors of a response have a bounded size (ASVS V4.3.1, ADR-012): a message and the `path` of an
  error cut each name that the client chose at 64 characters, a printed list or map is cut after 256
  bytes, and a response lists 100 errors, then one entry that says there are more. A client that finds a
  field by the `path` of its error needs aliases of up to 64 characters. `onError` still receives
  every field error, with the same cut `path`.
- The checks of variable usages no longer slow down with the number of variables of an unknown type.
- An error that prints a value of the request reads only the printed part of each string and name in it,
  so its cost no longer grows with their length.

### Fixed

- A null in a list of non-null items is refused also when a variable carries it, as the GraphQL
  specification asks: the field fails with `BAD_USER_INPUT`. Before, its resolver got the null. This
  concerns operations that use a nullable variable with a default as an item of such a list: a client
  that wants the default leaves the variable out.
- Composer requires `ext-mbstring`: the printer of error values calls it, so an installation without
  it failed at run time.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- The tests that expect a refusal form the suite `fail-closed`, which `composer security` runs.

- The project uses KaririCode DevKit 1.15.0, whose own cognitive complexity
  checks (Specification 4.10.1, E-099) replace the abandoned external rule.
  CI PHAR pins and the tool lock are updated; the analysis
  scope and complexity limits are unchanged.

- The baseline of the instruction counts was measured again with PHP 8.4.28 and Valgrind 3.24.0; the
  workloads and the 1% tolerance are unchanged.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- `Contract\Resolver` says that an implementation keeps the parameter names: the executor passes the
  arguments by name.
- SPEC-001 no longer calls internal six types that the compatibility promise covers.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). The DataLoader example runs and
  shows one batch, and *Limits* names the parser that the application brings.

## [6.0.2] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [6.0.1] — 2026-12-18

### Changed

- Requires kariricode/router ^6.0, the release of the router that follows
  KaririCode Specification 4.8.1. The package reads only its `RequestNormalizer` contract and `NormalizedRequest`, which 6.0 keeps as
  they were, so its behaviour does not change; the lock moves to
  kariricode/router 6.0.0 and kariricode/exception 2.2.1.

## [6.0.0] — 2026-12-18

Each failure is a final class of its own, and the package declares
KaririCode Specification 4.8.1 (ADR-009, ADR-010). Responses keep their 5.x
wording; the classes, the named constructors and five families change.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074): 21 classes and
  61 named constructors replace the six classes of 5.x, and no named
  constructor takes text from its caller. `SchemaException`,
  `InvalidOperationException` and `CoercionException` become the interfaces
  of their blocks, so a `catch` of them keeps working;
  `ExecutionException` becomes `InvalidBatchResultException` and
  `ConfigurationException` becomes `InvalidSettingException`. The README's
  "Upgrading from 5.x" maps each 5.x named constructor to its 6.0
  replacement.
- **Breaking:** families follow who fixes the failure (E-075, E-076): a name
  or an empty selection set of the operation document (GQL_2630, 2631) is
  `Protocol`; a source location (GQL_2632), a resolved value and a null for
  a non-null field (GQL_2641, 2642), a batch result (GQL_2650) and a request
  the normalizer did not claim (GQL_2680) are `Configuration`.
- **Breaking:** `Name::check()` takes a `DocumentElement` and
  `Members::index()` the name of the type that owns the members.
- **Breaking:** a custom scalar refuses a value with
  `InvalidInputValueException::notRepresentable()` or
  `InvalidOutputValueException::notRepresentable()` instead of
  `CoercionException::invalidInput()` and `invalidOutput()`, which took a
  reason.
- The messages of the type system name schema coordinates
  (`"Query.user(id:)"`); a message about the operation document and the
  `getMessage()` of an input failure no longer contain what the client sent,
  which stays in the typed data of the failure (E-047). The client message
  of a coercion failure keeps the graphql-js wording.
- Declares KaririCode Specification 4.8.1; CI installs KaririCode Devkit
  1.9.0, pinned by its SHA-256.
- The 28 inline type overrides that Psalm or PHPStan needs name the
  limitation they work around; three that hid nothing are gone (E-077).
- Test methods carry `#[Test]` and no `test` prefix (§19.8).

### Added

- `SchemaElement` and `DocumentElement`, the kinds of element a failure
  names, as typed data.
- The instruction lanes `graphql-query` and `graphql-input` with their
  baseline, run by `composer perf-cachegrind` (§13.4, E-078, ADR-010).
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php`; the
  named constructors, their client messages and the absence of input values
  from every message are tested one by one.
- ADR-009 and ADR-010; ADR-004 and ADR-005 carry an amendment.

## [5.0.0] — 2026-12-17

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\GraphQL\DataLoader\` | `KaririCode\GraphQL\Core\DataLoader\` |
  | `KaririCode\GraphQL\Definition\` | `KaririCode\GraphQL\Core\Definition\` |
  | `KaririCode\GraphQL\Error\` | `KaririCode\GraphQL\Core\Error\` |
  | `KaririCode\GraphQL\Execution\` | `KaririCode\GraphQL\Core\Execution\` |
  | `KaririCode\GraphQL\Language\` | `KaririCode\GraphQL\Core\Language\` |
  | `KaririCode\GraphQL\Schema\` | `KaririCode\GraphQL\Core\Schema\` |
  | `KaririCode\GraphQL\Type\` | `KaririCode\GraphQL\Core\Type\` |
  | `KaririCode\GraphQL\Validation\` | `KaririCode\GraphQL\Core\Validation\` |

- The tests mirror the new folders.
- Requires kariricode/router ^5.0, which moved its folders the same way.
- The lock moves to kariricode/contract 2.16.1, kariricode/exception
  2.1.12 and kariricode/router 5.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.1.0] — 2026-12-12

### Fixed

- A field error that the caller can act on was masked as "Internal server
  error.". An exception of a kariricode/contract family the caller can act
  on (`NotFound`, `Unauthenticated`, `PermissionDenied`, `Validation`,
  `Protocol`, `Conflict`, `ResourceExhausted`) now carries the text of its
  kariricode/exception `Failure`, with `extensions.code` its category,
  `reason` the component's code and `retryAfterSeconds` its delay
  (ADR-008, KaririCode Specification ADR-001). Faults of the server stay
  masked as ADR-005 says.

### Changed

- Requires kariricode/exception `^2.1` (and through it kariricode/contract
  `^2.14.1`).

## [4.0.0] — 2026-11-28

The first release published from this repository. The 4.0 line was
developed outside it and delivered as a tarball (2026-03-03), which no
one could install as a working engine: its tests ended with 8 errors and
1 failure, and its executor dropped the items of list fields. This
release keeps the tarball's version and scope — an execution engine that
leaves parsing to a parser, with DataLoader and router integration — and
replaces its implementation in the conformance pass to KaririCode
Specification V4.3.3.

### Spec V4.3.3 conformance (2026-11-28)

**Breaking** (against the tarball)

- The executor runs a typed `Language\Operation` instead of nested
  selection arrays with `__args` keys; `Executor::execute()` replaces
  `QueryExecutor::execute()` and takes the operation, the variables, the
  root value and a context of any type (ADR-001).
- `Schema\Schema` replaces `GraphQLSchema` and the `Schema` and
  `TypeRegistry` contracts; it collects the types it reaches, adds the
  built-in scalars and validates the type system when built
  (`SchemaException`, 2601–2612).
- Fields take a list of `Argument`s and a resolver that is a `Closure` or
  a `Contract\Resolver` with `resolve($source, $arguments, $context,
  $info)`; types take lists of fields instead of name-keyed maps.
- Every exception carries a code from block GQL 2600–2699 and implements
  `Exception\GraphQLException` (ADR-004); the `GraphQLException` class
  and `ExecutionException`'s variable factories are gone.
- `GraphQLNormalizer` claims PSR-7 server requests that carry a parsed
  `Operation` in the attribute `GraphQLNormalizer::ATTRIBUTE`, maps them
  to the request path, and refuses mutations over GET (ADR-002).
- `DataLoader::load()` returns a `Deferred` the executor batches;
  `loadAndGet()`, `get()` and `has()` are gone (ADR-006).
- `ExecutionContext`, `FieldResolver`, `InMemoryTypeRegistry`,
  `DirectiveLocation` and `GraphQLError::fromException()` are gone; the
  default resolver no longer calls `get*()` methods.

**Added**

- Request validation: fields on their types, `__typename`, arguments and
  required arguments, literal values, leaf and composite selections,
  fragment conditions, `@skip` and `@include`, field merging, variable
  definitions and usages (ADR-007).
- `ExecutionLimits` (depth 15 and 1000 field selections by default),
  checked before any resolver runs.
- Variable and argument coercion with defaults, `Undefined` for absent
  values, `EnumLiteral` for enum literals.
- Value completion: non-null checks with null propagation, lists of any
  iterable, scalar and enum serialization, abstract types through
  `resolveType`, `isTypeOf` or `__typename`, serial mutations.
- `ScalarType` for custom scalars; the built-in scalars with the
  coercion rules of the specification (`Type\Scalars`).
- `EnumType` from a list of names, name => value, `EnumValue`s or a PHP
  enum (`fromEnum()`).
- `Contract\ClientSafe` and `onError`: resolver failures are masked
  unless marked safe, and every field error reaches the callback
  (ADR-005).
- `Execution\Deferred` and a per-execution queue; `DataLoader` with
  `loadMany()`, `prime()`, `clear()`, `clearAll()`, `dispatch()` and
  `maxBatchSize`.
- Response errors with `locations` from `Language\Location`, `path` and
  `extensions.code`.
- 29 conformance tests over the sources, the manifest and the docs.

**Changed**

- Requires PHP ^8.4, `kariricode/exception` ^2.0.3, `kariricode/router`
  ^4.1 and `psr/http-message` ^2.0; `composer.lock` is committed and the
  gates run through KaririCode Devkit (ADR-003).

**Fixed** (defects of the tarball)

- A field of a list type completed its sub-selection against the list
  itself: `{ users { name } }` answered `{"users": {"name": null}}`.
- A field with `__args` skipped its sub-selection and returned the whole
  resolved value, fields the query never selected included.
- Resolver exception messages went to the client verbatim (SQL errors,
  paths, secrets).
- The depth limit applied only while values were non-null, so the test
  for it failed; it now applies to the document, before execution.
- Non-null types were never enforced and wrappers inside lists were not
  completed; arguments got no defaults and variables were never applied.
- `EnumType` from a list of names (as the README showed) knew none of
  them; `DataLoader` fetched one key per call and refetched keys whose
  value was null.
- `GraphQLNormalizer` duck-typed any object with an `operationType`, and
  the package did not require the router whose interface it implemented.
- `Argument` used the string `__NO_DEFAULT__` as its "no default" marker;
  `DirectiveLocation::fromSdlName()` kept a static cache.

### Tarball (2026-03-03, never published)

The tarball shipped 27 source files, 115 tests (8 errors, 1 failure),
ADR-001 (parser-agnostic execution), ADR-002 (router integration) and
SPEC-001, with no lock, no static analysis, no mutation testing and no
CI. Both ADRs are revised in place by this release.
