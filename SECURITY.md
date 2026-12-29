# Security Policy — kariricode/graphql

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0,
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification 4.11.0 §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 6.x | Supported |
| < 6.0 | Not supported |

## Threat Model

The package executes operations a client sends against a schema the
application defines. The schema, the resolvers and the configuration
are trusted; the operation and its variables come from the client and
are not: the client chooses which fields, how deep, with which
arguments, and it reads every message the response carries. The threats
are an operation that makes the server do unbounded work, a response
that leaks internal detail or data the client did not ask for, input
that reaches resolvers without being checked, a mutation triggered
across sites, and data cached for one request that serves another.

```
client ─► parser ─► Operation ─► OperationValidator ─► ValueCoercer ─► Run ─► resolvers
          (text)     (values)     limits, rules        variables        coercion, completion
                                  ▲                                     errors masked unless ClientSafe
          router: GraphQLNormalizer refuses mutations over GET          onError(Throwable, path)
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Deep or wide operations exhausting the server | `ExecutionLimits` bounds the nesting of fields and of inline fragments, the number of both, the number of values in arguments, directives and variable defaults, each counted at every field that uses it, and the length of every name; `LimitChecker` also bounds the nesting of argument values and of variable types (ADR-011). Checked before any other rule and any resolver; the measurement stops at the limits, field merging is checked once per selection set of a field, and the arguments of a field are coerced once per execution | List sizes are the resolvers' to bound (a `first` argument), and the arguments for which a custom scalar builds an object are coerced again for each item: `maxValues` bounds that work, so raise it with care; the parser must bound the size and the nesting of the text it reads, and the JSON decoder the nesting of the variables | V4.3.1 |
| A small request answered with very large data | The response repeats an alias or a field name in every object that holds it, so `ExecutionLimits` refuses a name longer than 256 characters by default (ADR-011) | The size of `data` still grows with the number of fields and with the lists that resolvers return | V4.3.1 |
| A small request answered with very large errors | A message cuts each name at 64 characters and ends at 1024, the `path` of an error cuts each response key at 64, and a response lists 100 errors at most (ADR-012) | The messages that resolvers throw are the application's; `onError` receives every field error, so a log that must stay small samples them | V4.3.1 |
| Schema discovery | No introspection (`__schema`, `__type` fail validation) | `__typename` is answered; validation messages tell whether a field that the client wrote exists, and name types and the required arguments and input fields that it left out | V4.3.2 |
| Internal detail in error messages | Exceptions become "Internal server error.", except `ClientSafe` ones and those of a kariricode/contract family the caller can act on (ADR-008); output coercion errors name the type of a value, never the value; validation messages quote only what the client sent, each name and string cut at 64 characters | A `ClientSafe` message, and the message of a Validation, Protocol or NotFound exception, is the application's responsibility | V16.5.1 |
| Client input in logs | The `getMessage()` of every failure names what the schema defines; a value the client sent (a name in its document, a variable or argument value) is typed data of the failure (`$name`, `$value`), never text of the message, so a log of the message keeps no input of a client; the `path` that `onError` receives holds the aliases of the client, each cut at 64 characters; only the client message of a coercion failure prints the value, back to the client that sent it (E-047, ADR-009) | A handler that logs `$value`, or the client message, logs the input | V16.2.5, V16.3 |
| One resolver changing what another one reads | Resolvers share the coerced arguments of a field only when its scalars built immutable values; objects and resources are built again for each item (ADR-011) | An object in a variable, in the schema or in the context is the same for every resolver | V8 |
| Data the client did not select | Results are completed field by field from the selection set; a resolver that returns more is cut to what was asked | Resolvers decide what each field may read; authorization is theirs | V8 |
| Unchecked input reaching resolvers | Variables and arguments are coerced to their declared types before resolvers run: unknown input fields, wrong scalars, nulls in non-null positions are rejected; custom scalar parse failures are masked | Business rules on values (ranges, ownership) stay with the resolvers | V2.2 |
| Mutations triggered across sites | `GraphQLNormalizer` claims a mutation only from POST | Content-type and CSRF checks for POST belong to the HTTP layer | V3.5 |
| One request's data serving another | `DataLoader` caches per instance; no static state anywhere in the package | Applications must create loaders per request | V8 |
| A broken schema serving requests | `Schema` validates the type system when built and throws `SchemaException` | — | V13 |

## ASVS 5.0

The package declares level 2. The controls above map to the tests below. Those
that send a hostile operation or inject a fault and expect a refusal form the
suite `fail-closed`: `kcode test --group=fail-closed`, part of `composer security`.

| Control | Test |
|---|---|
| Depth, size and nesting limits, before resolvers | `LimitCheckerTest`, `OperationValidatorTest::aConflictInsideNestedFragmentsIsReportedOnce`, `ExecutorTest::limitsApplyBeforeAnyResolverRuns`, `aHostileFragmentNestingIsRefusedBeforeAnyResolverRuns`, `aLongAliasIsRefusedBeforeAnyResolverRuns`, `BlogApiTest::anAbusiveQueryIsRejectedBeforeAnyLoad` |
| Arguments coerced once, mutable ones for each item | `FieldArgumentsTest` |
| Bounded size and number of errors | `OperationValidatorTest::aLongNameSharedByManyFieldsDoesNotGrowTheErrors`, `onlyTheFirstHundredErrorsAreListed`, `ExecutorTest::aLongAliasIsCutInThePathOfAnError`, `aResponseListsTheFirstHundredFieldErrorsAndOnErrorReceivesAll`, `ValueCoercerTest::theErrorsOfVariablesQuoteNoLongNameAndStopAfterTheFirstHundred` |
| No introspection | `OperationValidatorTest::selectionErrorsAreReported` (introspection cases) |
| Masked resolver errors, reported to onError | `ExecutorTest::aFieldErrorBecomesNullWithAnErrorAtItsPath`, `aClientSafeExceptionShowsItsOwnMessageAndExtensions` |
| Output errors carry no values | `ScalarsTest::serializeRejectsWhatWouldLoseInformation` |
| No client input in messages | `NamedConstructorsTest::aRefusedValueStaysOutOfEveryMessage`, `LanguageTest::aModelNoDocumentCanProduceIsRejected` |
| Only selected fields reach the response | `ExecutorTest::whatTheClientDidNotSelectStaysOutOfTheResponse`, `fieldsResolveInDocumentOrderWithAliases`, `BlogApiTest` |
| Input coerced before resolvers | `ValueCoercerTest`, `OperationValidatorTest::literalArgumentValuesAreCheckedAgainstTheirTypes` |
| Mutations only over POST | `GraphQLNormalizerTest::otherRequestsAreLeftToOtherNormalizers` |
| Per-request caches | `DataLoaderTest::aLoaderNeverServesWhatAnotherOneHolds`, the conformance rule on static state |
| No secrets committed | `kcode secret:scan` and its self-test |

## Supply Chain

- Runtime dependencies are `kariricode/exception` (the bases of the
  exceptions; it builds on `kariricode/contract`), `kariricode/router` and
  `psr/http-message` (both only for `GraphQLNormalizer`, which reads a
  request), and the PHP extension mbstring (cutting long texts in
  messages); no HTTP client, no parser, no network access.
- `composer.lock` and `devkit.lock` are committed, resolved from Packagist
  with a clean Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, scans the tree for secrets and runs the `fail-closed` suite.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a
  verified checksum, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## Hardening checklist for applications

- Set `ExecutionLimits` to what your clients need, and bound list sizes
  in resolvers with arguments such as `first`.
- Bound the size of the request body before parsing it.
- Create DataLoaders per request, in the context.
- Pass `onError` and log what it receives; throw `ClientSafe`
  exceptions only with messages meant for clients.
- Check authorization in resolvers; the engine only checks types.
- Register mutation routes for POST bodies with a JSON content type.
