# QD-V4110-COMPLIANCE: kariricode/graphql

Quality record of version 6.1.1 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2027-01-02 on revision [`7fe9fa08a`](https://github.com/KaririCode-PHP/graphql/commit/7fe9fa08a144079aec9fd5d9587f090a864f3f56),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commit after it adds the version, its date and these results, and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 129 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 375 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 100 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | graphql-query: 1,582,231,239 opcache (+0.47%), 1,310,423,507 jit (+1.29%); graphql-input: 93,031,172 opcache (+0.07%), 73,478,662 jit (+1.69%) instructions per steady pass; the change is against 6.1.0, counted on the same machine | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 650 tests, 9,868 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.81% (1,556 of 1,559), domain 99.75% (1,211 of 1,214); branches not counted for this version | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 2,368 mutants, 40 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 40 tests, 7,821 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 253 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 91 run, 6 illustrative | pass |

## Reproduction

[CI run 53239831258](https://github.com/KaririCode-PHP/graphql/actions/runs/53239831258) ran every check above except coverage and the instruction counts,
which CI does not repeat. Another job ran the same 650 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage of the lines ran on the same revision with PHP 8.4.29 and PCOV. The domain is `src/Core`.
The instruction counts of 6.1.0 and of this revision ran on one machine, in containers without network, with PHP 8.4.29 and the
Valgrind of Debian.

## Not automated

Two gates wait for a reviewer, and are **open** for 6.1.1:

- **G2, the content:** C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6).
- **G3:** a manual review for P0 issues.

The corrections since 6.1.0 were written or integrated by an AI agent (Claude), which does not review its own work. G4 is met:
`composer.json` declares both levels, and the conformance tests check it. The review of 6.1.0 is in
[its record](https://github.com/KaririCode-PHP/graphql/blob/v6.1.0/docs/quality/QD-V4110-COMPLIANCE.md); it does not cover what changed since.
