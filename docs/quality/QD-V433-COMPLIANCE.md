# QD-V433-COMPLIANCE: kariricode/graphql 4.0.0

- **Status: PASS** (automated gates)
- **Date:** 2026-11-28
- **Component:** kariricode/graphql 4.0.0; kariricode/exception ^2.0.3 (2.0.3 locked), kariricode/router ^4.1 (4.1.0 locked), psr/http-message ^2.0 (2.0 locked); kariricode/contract 2.12.1 through the exception package
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2; GraphQL October 2021
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[46148724693](https://github.com/KaririCode-PHP/graphql/actions/runs/46148724693)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the lowest
dependencies (kariricode/contract 2.11.0, kariricode/exception 2.0.2,
kariricode/router 4.1.0, psr/http-message 2.0), at `8950087`. The status
turns FAIL if a gate fails. PASS covers the automated gates (G1, G4, G5,
G6); G3 needs a second reviewer (§8). No score is
assigned (E-006). This is the first quality record of the package: the
4.0 tarball had no gate, and its 115 tests ended with 8 errors and 1
failure.

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-28 (§2). CI reported the same tests (463,
5,599 assertions) and two mutants fewer (1,767 mutants: 1,751 killed, 8
timed out, 8 escaped; MSI 99.55 %).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 463 tests: unit 429, integration 5 (whole requests against the blog schema, encoded as JSON), conformance 29 | pass |
| Conformance | `composer test-conformance` | all pass | 29 tests: `ArfaConformanceTest` 26 (24 rules and 2 documentation checks, §3), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; `#[\Override]` required; `NoInterfaceProperties` suppressed in `psalm.xml` (tool limitation, ADR-003) | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 102 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 273 methods; no accepted breach (empty baseline); one soft warning: `SchemaException` has 12 public methods (soft budget 10) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 1,769 mutants: 1,753 killed, 8 timed out, 8 escaped; MSI 99.55 %, covered-code MSI 99.55 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 99.73 %
(1,098 of 1,101 statements; PCOV, `phpunit --coverage-clover`); §29.1
sets no coverage budget, mutation testing is the gate (§7). The three
statements left are defensive branches validation makes unreachable:
the executor's answer for a missing root type, a field the parent type
does not define, and a value validated against a type that is not an
input type.

`composer sbom` writes a CycloneDX 1.5 document with 4 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
kariricode/router 4.1.0, psr/http-message 2.0).

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-003): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` GQL 2600–2699 |
| Error codes | `GqlCode`, 21 codes in 2601–2690, prefix GQL; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§8) |

## 3. Conformance Rules (§29.2)

`tests/Conformance/ArfaConformanceTest.php`; all 26 pass.

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 summary; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| Values (29 listed: types, definitions, the operation model, errors, results, limits, the schema) are final readonly | §5.2 |
| Readonly classes declare no property hooks, nor `readonly` again inside | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters (no parameter) or setters (one parameter) | §18 |
| Regular expressions anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family and calls of a callable the application supplies are exempt) | §30 |
| Contracts are interfaces (9) | §5, §31 |
| Enums are pure unless an external contract reads the value (`GqlCode`), with the justification written down | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception belongs to exactly one contract family, implements the package marker and extends a kariricode/exception base | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range; the runtime is PHP, kariricode/exception, kariricode/router and psr/http-message; no `require-dev` | §29.3 G4, E-044, §31 |
| kariricode/router and PSR-7 are imported only by `Integration\` | §31 |
| `object` parameters only where kariricode/router's RequestNormalizer has them (its ADR-002) | §30 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 7 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, the ADRs, the SPEC, this record and the sources cite
Spec V4.3.3. CHANGELOG.md keeps the record of the tarball.

`CodeBlockRegistryTest` checks that `GqlCode` is a valid code table, that
the installed CODE-BLOCKS.md leaves 2600–2699 and the prefix GQL to this
package (and, where it lists the block, that the row matches), and the
documented sub-ranges.

## 4. Error Model (§8)

Every exception implements the marker `GraphQLException`, which declares
`$errorCode` (ADR-004): `SchemaException` (Configuration; 2601–2612),
`InvalidOperationException` (Validation; 2630–2632), `CoercionException`
(Validation and ClientSafe; 2640–2642), `ExecutionException` (Runtime;
2650), `UnsupportedRequestException` (Validation; 2680) and
`ConfigurationException` (Configuration; 2690). `getCode()` is the
`GqlCode` number; messages start with `[GQL_<code>]` and quote names.
`execute()` throws none of them: request and field failures are response
errors with `extensions.code` (ADR-005).

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| Depth and size limits before any resolver (V4.3.1) | `LimitCheckerTest`, `ExecutorTest::limitsApplyBeforeAnyResolverRuns`, `BlogApiTest::anAbusiveQueryIsRejectedBeforeAnyLoad` |
| No introspection (V4.3.2) | `OperationValidatorTest::selectionErrorsAreReported` (introspection cases) |
| Resolver messages masked unless ClientSafe; every failure reported to `onError` (V16.5.1) | `ExecutorTest::aFieldErrorBecomesNullWithAnErrorAtItsPath`, `aClientSafeExceptionShowsItsOwnMessageAndExtensions`, `BlogApiTest::aQueryWithVariablesFragmentsAndAPartialFailure` |
| Output errors carry types, not values | `ScalarsTest::serializeRejectsWhatWouldLoseInformation`, `EnumTypeTest::serializeComparesWithIdentity` |
| Only selected fields reach the response | `ExecutorTest`, `BlogApiTest` (complete responses compared) |
| Input coerced and checked before resolvers (V2.2) | `ValueCoercerTest`, `OperationValidatorTest` |
| Mutations claimed only from POST (V3.5) | `GraphQLNormalizerTest::otherRequestsAreLeftToOtherNormalizers` |
| Per-request caches, no static state | `DataLoaderTest`, the conformance rule on static state |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 6. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Base | the only tarball, kariricode-graphql-v4.0-arfa-1.3 (2026-03-03), as 4.0.0 | no other line exists; the repository was empty and nothing is published, so the tarball's version stands |
| Scope | a full rework of the executor, the scope kept | the tarball dropped list items, leaked unselected fields and exception messages, enforced no type; its classes and tests could not be kept (CHANGELOG) |
| Operation model | typed values a parser builds; no named fragments | the array format could not express GraphQL and was misread by its own executor (ADR-001) |
| Default resolver | arrays, ArrayAccess, public properties; no method calls | a field name must not choose a method to call (ADR-001) |
| Errors | masked unless ClientSafe; `onError` for all | ASVS V16.5.1 (ADR-005) |
| Deferred values | a synchronous promise on a per-execution queue | batching without static state or a promise dependency (ADR-006) |
| Not executed | subscriptions, introspection, custom directives; simplified field merging | rejected by validation, never ignored (ADR-007) |
| Code block | 2600–2699 under GQL, already claimed for this package at import | registry |
| Psalm | `NoInterfaceProperties` suppressed | Psalm 6.19 does not model PHP 8.4 interface properties; PHPStan and PHP check them (ADR-003) |
| §30 and callables | calls of a callable the application supplies are exempt | the package cannot know their parameter names |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 7. Mutation Testing

Infection 0.35.5 with `infection.json5`: every default mutator on `src`,
the unit and integration suites, only the test cases that cover each
mutant, a 5 s time-out.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement, after the rework | 1,819 | 79 | 95.66 % | 95.66 % |
| 2 | tests for limits, merging, unknown members after the first, custom types, mutation paths; redundant branches removed (wrapper mismatches, unreachable match arms, the Pending branch of non-null completion); duplicate names through `Duplicates` | 1,769 | 9 | 99.49 % | 99.49 % |
| 3 | tests for repeated variables and `Duplicates` | 1,769 | 8 | 99.55 % | 99.55 % |

Run 3 is this record's. The time-outs are loop mutants (`while` over
list and non-null wrappers) that never end, detected at the time-out.
The escaped mutants are equivalent:

| File | Escaped | Why equivalent |
|---|---|---|
| `Execution/Run.php` | 3 | the `$pending` flag of object and list completion only avoids wrapping synchronous values in a Pending; forcing it on gives the same data, errors and batches, later |
| `DataLoader/DataLoader.php` | 1 | `queued[$key] = true` → `false`: membership is read with `array_key_exists`, never the value |
| `Validation/VariableValidator.php` | 2 | `used[$name] = true` → `false`, read with `array_key_exists`; `locationDefault` of a variable default's check, where only the presence of a variable is read |
| `Validation/LimitChecker.php` | 1 | the initial depth `0` → `-1`: a selection set is never empty, so its first field sets the depth |
| `Schema/TypeCollector.php` | 1 | the early return for a type already collected: collecting it again revisits the same fields; a cycle of instances cannot be built |

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists GQL 2600–2699 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | Subscriptions, introspection, interfaces implementing interfaces, full field merging (ADR-007) | an ADR adds each |
| 4 | Escaped mutants (§7) | each is killed by a test or stays documented as equivalent |
