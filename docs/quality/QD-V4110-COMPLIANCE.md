# QD-V4110-COMPLIANCE: kariricode/graphql

Quality record of version 6.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`a8e0bdfc7`](https://github.com/KaririCode-PHP/graphql/commit/a8e0bdfc76aa7ce1858640d31149cb4cc3cee676),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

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
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | graphql-query: 1,574,767,553 opcache (-4.82%), 1,293,513,267 jit (-5.32%); graphql-input: 92,967,272 opcache (-4.04%), 72,239,364 jit (-6.75%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 644 tests, 9,856 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.81% (1,541 of 1,544), domain 99.75% (1,196 of 1,199); branches: 92.86% (1,639 of 1,765), domain 92.50% (1,442 of 1,559) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 2,333 mutants, 30 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 40 tests, 7,821 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 253 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 91 run, 6 illustrative | pass |

## Reproduction

[CI run 52397787787](https://github.com/KaririCode-PHP/graphql/actions/runs/52397787787) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`a8e0bdfc76aa7ce1858640d31149cb4cc3cee676`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review compared the documents with the code, and its corrections are in. This review read every later change, the README, SECURITY.md, SPEC-001 and the 6.1.0 changelog section. It moved the corrections in the changelog before the other changes, and added the accepted versions of the dependencies and one limit to the README. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect was found, and the open point of the earlier review is closed: a null that a variable carries into a list of non-null items is refused. With 8,000 random types, literals and variable values the result was what the GraphQL specification asks for, and 6.0.2 differed only where it let such a null pass; an executor that ran several operations kept nothing from the earlier ones. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README, SPEC-001 and SECURITY.md. The row on unchecked input now states what the code does, as the probes and a new test show; the other rows and their code have not changed since the earlier review, which checked them. |

No parser of GraphQL text was tried with the package. Two limits stay open as in 6.0.2, and the README names them: a selection whose fields are all left out by @skip or @include is written as an empty list instead of an empty object, and a conflict that involves fragments on different types can be missed. The full test suites, the static analysis and the mutation testing were not repeated by the reviewer.
