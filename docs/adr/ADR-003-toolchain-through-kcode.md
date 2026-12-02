# ADR-003: Quality Gates through KaririCode Devkit, with the Root Configs

## Status

Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1) — V4.0.0

## Date

2026-11-28

## Context

The 4.0 tarball had a `composer.json` requiring only PHP, a PHPUnit 11
`require-dev`, one test suite and nothing else: no lock, no static
analysis, no coding standard, no mutation testing, no security checks,
no CI. Its normalizer used kariricode/router without requiring it, so 8
of its 115 tests errored; one more failed (the depth limit).

KaririCode Specification V4.3.3 §29.1 names eight gates: the tests, the
conformance suite, PHPStan at level max, Psalm at error level 1, PER
Coding Style, the §13 complexity budgets, mutation testing with MSI ≥
80, and security. The ecosystem runs them through KaririCode Devkit with
the configs a component commits (`'root_configs' => true`).

### Prior Art

- KaririCode Devkit 1.2.2 (`kcode init`, `kcode test`, `kcode run`).
- kariricode/logging ADR-003, kariricode/service-client ADR-005 and
  kariricode/configurator ADR-009: the same move, with the shared
  `tools/complexity.php`, `tools/sbom.php` and secret scan.

## Decision

| Item | Before (4.0 tarball) | Now |
|---|---|---|
| Runtime | PHP only; kariricode/router used, not required | PHP ^8.4, `kariricode/exception` ^2.0.2 (ADR-004), `kariricode/router` ^4.1 and `psr/http-message` ^2.0 (ADR-002) |
| Tools | PHPUnit in `require-dev` | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4 and tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `composer.lock` | none | committed, resolved from Packagist with a clean Composer home; `export-ignore` |
| Suites | unit | unit, integration (whole requests) and conformance; warnings, notices, deprecations and risky tests fail |
| Static analysis | none | PHPStan level max on `src` and `tests` with the strict, PHPUnit and cognitive rules; Psalm level 1 on `src`, no baseline, `#[\Override]` required |
| Style, complexity | none | PER-CS 3.0 (E-046); `kcode complexity` with an empty baseline |
| Mutation, security | none | `composer mutation` (MSI ≥ 80, covered MSI ≥ 80); `composer security`: validation, audit of both locks, secret scan |
| CI | none | the gates on PHP 8.4 with pcov, kcode pinned by version and SHA-256, actions by commit SHA; the suites on PHP 8.5 with the lowest versions the constraints allow |
| `extra` | `arfa` | `kariricode`: `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` GQL 2600–2699; `branch-alias` `4.x-dev` |

Psalm 6.19 does not model PHP 8.4 interface properties
(`NamedType::$name`, `AbstractType::$resolveType`,
`Selection::$directives`, `GraphQLException::$errorCode`); `psalm.xml`
suppresses `NoInterfaceProperties`, as kariricode/console does. PHP
enforces those properties on every implementation and PHPStan checks
them.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Consequences

### Positive

- The package installs and runs the same gates, commands and versions as
  the other components; both locks are audited.

### Negative

- `composer install` alone does not bring the tools; contributors
  install kcode once (CONTRIBUTING.md).
- One Psalm issue type is suppressed until Psalm models interface
  properties.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Tools in `require-dev` | their dependencies enter the component's lock and audit surface |
| Interface methods instead of interface properties | every type would expose `name()` beside `$name` to satisfy one tool |
| Baseline the findings | the rework replaced the code the findings were about |

## References

- KaririCode Specification V4.3.3 §13, §19, §24, §25, §29, §30, §31, §32; errata E-045, E-046.
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
- kariricode/logging ADR-003, kariricode/console `psalm.xml`.
- ADR-002, ADR-004.
