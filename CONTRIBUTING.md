# Contributing to KaririCode GraphQL

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification 4.11.0**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`):
  the release that `.github/workflows/ci.yml` pins by version and SHA-256,
  installed once; pcov or Xdebug for mutation testing

```bash
git clone https://github.com/KaririCode-PHP/graphql.git
cd graphql
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-003)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed suite
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` | valid manifest and lock, no advisories in either lock, no secrets, the `fail-closed` suite OK |
| Fail-closed suite (§24.2) | `kcode test --group=fail-closed` | OK: each hostile operation or injected fault is refused |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in the QD-V433 record.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values (types, definitions, the
   operation model, results) are `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names.
4. No global or static mutable state: one executor serves many requests;
   the state of an execution lives in its `Run`, caches in DataLoader
   instances.
5. `execute()` never throws: validation and coercion failures become
   response errors, resolver failures field errors (ADR-005).
6. Nothing internal reaches a response: exceptions are masked unless
   `ClientSafe`, output errors name types, not values.
7. Every exception carries a code from block 2600–2699 and implements
   `Exception\GraphQLException` (ADR-004); `src` throws no SPL exception.
   Each code has its own final class, built only by named constructors that
   take no text; a value a client sent is typed data, never text of the
   message (ADR-009, Specification 4.8.1 §8.4).
8. Calls with three or more arguments name them (Specification 4.11.0 §30).
9. A change on the path of a request keeps the lanes `graphql-query` and
   `graphql-input` within 1% of their baseline: run `composer
   perf-cachegrind` (Valgrind), and move the baseline only in a reviewed
   commit (ADR-010).

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Specification 4.11.0 §17).
- No tautological docs ("Gets the…", "Executes the…", "Represents a…") and
  no `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test that fails on the previous code.
- `tests/Support/Blog.php` is the shared schema; unit tests build small
  schemas of their own where a case needs one; integration tests run
  whole requests and encode the response.
- Build exceptions inside a test, not in a data provider, so mutation
  testing attributes their messages to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
