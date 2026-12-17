# SPEC-001: KaririCode\GraphQL 4.0

- **Version:** 4.0.0
- **Standards:** KaririCode Specification V4.3.3; ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2; GraphQL October 2021
- **Error code block:** GQL 2600–2699 (ADR-004)

## 1. Purpose

Execute GraphQL queries and mutations against a schema the application
defines: validate the schema once, validate each operation with limits,
coerce its variables and arguments, resolve and complete its fields with
null propagation and batched Deferred values, and answer with data and
errors that never carry internal detail. Parsing is not part of the
package (ADR-001).

## 2. Architecture

```
src/
├── Contract/      Type, NamedType, InputType, OutputType, LeafType, CompositeType, AbstractType, Resolver, ClientSafe
├── Core/
│   ├── DataLoader/ DataLoader
│   ├── Definition/ FieldDefinition, Argument, EnumValue, Undefined
│   ├── Error/     GraphQLError, ValuePrinter
│   ├── Execution/ Executor, ExecutionLimits, ExecutionResult, ResolveInfo, Deferred; Run, FieldCollector, ValueCoercer,
│   │              VariableValues, Pending, Queue, Position, Scope, Bubble (internal)
│   ├── Language/  Operation, Field, InlineFragment, Directive, Variable, EnumLiteral, VariableDefinition, Location, Selection, Name
│   ├── Schema/    Schema; TypeCollector, SchemaValidator, TypeComparator (internal)
│   ├── Type/      ScalarType, EnumType, ObjectType, InterfaceType, UnionType, InputObjectType, ListType, NonNullType;
│   │              Scalars, Members, Notation
│   └── Validation/ OperationValidator, LimitChecker, SelectionValidator, ValueValidator, VariableValidator, MergeChecker,
├── Enum/          OperationType, ScalarTypeName
├── Exception/     GqlCode, the marker GraphQLException and six final exceptions
└── Integration/   GraphQLNormalizer
                   Duplicates, Context, VariableUsage
```

## 3. Contracts

| Contract | Members | Implementations |
|---|---|---|
| Core\Type | — | every type, named or wrapper |
| NamedType | `$name`, `$description` | scalars, enums, objects, interfaces, unions, input objects |
| InputType / OutputType | — | input: scalars, enums, input objects, wrappers; output: scalars, enums, objects, interfaces, unions, wrappers |
| LeafType | `serialize()`, `parseValue()` | ScalarType, EnumType |
| CompositeType | — | ObjectType, InterfaceType, UnionType |
| AbstractType | `$resolveType` | InterfaceType, UnionType |
| Resolver | `resolve($source, $arguments, $context, $info)` | application classes |
| ClientSafe | `clientMessage()`, `extensions()` | CoercionException, application exceptions |

## 4. Schema

`new Schema(query, mutation?, subscription?, types)` collects the named
types reachable from the roots and `types` (fields, arguments,
interfaces, union members, input fields), adds the built-in scalars not
defined, resolves name references and validates (`SchemaException`):

| Rule | Code |
|---|---|
| names follow `[_A-Za-z][_0-9A-Za-z]*`; no `__` prefix; enum values not true, false, null | 2601, 2602 |
| one instance per type name; every referenced name defined | 2603, 2604 |
| distinct field, argument, interface, union member and enum value names | 2605 |
| objects, interfaces, input objects have fields; enums values; unions members | 2606 |
| field types are output types; argument and input field types are input types | 2607, 2608 |
| union members are object types; implemented types are interfaces | 2609, 2610 |
| an object implements each interface field with a covariant type, its arguments with equal types, and adds no required argument | 2611 |
| a non-null type does not wrap a non-null type | 2612 |

## 5. Request Lifecycle

`Executor::execute(Operation, variables, rootValue, context)`:

1. `LimitChecker`: depth ≤ `maxDepth` (root fields are level 1, inline
   fragments add none) and field selections ≤ `maxFields`; on failure,
   only these errors.
2. Subscriptions are rejected; the root type of the operation must exist.
3. `VariableValidator::definitions`, `SelectionValidator` (with
   `ValueValidator` and `MergeChecker`), `VariableValidator::usages`;
   any error → `ExecutionResult::rejected` (no `data`).
4. `ValueCoercer::variables` (§6.1.2): defaults, required variables,
   input coercion; any error → rejected with `BAD_USER_INPUT`.
5. `Run::execute`: root fields collected (`FieldCollector`, §6.3.2),
   executed in order (serially for mutations); each field: arguments
   coerced (§6.4.1), resolver called (closure, `Resolver`, or the
   default: array key, `ArrayAccess` offset, public property), value
   completed (§6.4.3).
6. The queue of Deferred values drains; `ExecutionResult::executed`.

## 6. Value Completion

| Type | Completion |
|---|---|
| any, value is a Throwable | thrown |
| any, value is a Deferred | queued; completed when it runs |
| NonNull | inner completed; null → `CoercionException` 2642 |
| null | null |
| List | each item of an iterable completed with its index in the path; not iterable → 2641 |
| Scalar, Enum | `serialize()` |
| Object | `isTypeOf` checked when set; sub-selections of all merged fields collected and executed |
| Interface, Union | `resolveType`, else the possible types' `isTypeOf`, else `__typename` of the value; must be a possible object type |

A failure at a position is recorded once (masked unless ClientSafe,
ADR-005) and the position becomes null; a non-null position passes the
null to its parent (`Bubble`), up to `data`.

## 7. Coercion

| Input | Variables (JSON values) | Literals |
|---|---|---|
| NonNull | null rejected | null rejected; a variable passes its value |
| List | a non-list is a list of one | a non-list is a list of one; absent variables in items are null |
| Input object | a map; unknown fields rejected; defaults; required fields | the same; absent variables leave the field to its default |
| Enum | a name string | an `EnumLiteral` |
| Scalar | `parseValue()` | `parseValue()`; an `EnumLiteral` is rejected |

Built-in scalars (`Core\Type\Scalars`): Int is 32-bit; results accept what
converts without loss (an integral float, an integer string, a boolean
for Int), inputs only their own kind (an integral float for Int, an
integer for ID).

## 8. Errors in Responses

| `extensions.code` | Source |
|---|---|
| `GRAPHQL_VALIDATION_FAILED` | LimitChecker, OperationValidator |
| `BAD_USER_INPUT` | variable coercion; argument coercion at run time |
| `INTERNAL_SERVER_ERROR` | masked exceptions, output coercion, null for non-null |
| application-defined | `ClientSafe::extensions()` |

Responses: `errors` first when present, then `data` when executed.
`locations` come from `Field::$location`; `path` lists keys and indexes.

## 9. Exceptions

| Code | Class | Family | Meaning |
|---|---|---|---|
| 2601–2612 | SchemaException | Configuration | type system rules (§4) |
| 2630 | InvalidOperationException | Validation | a name outside the syntax |
| 2631 | InvalidOperationException | Validation | an empty selection set |
| 2632 | InvalidOperationException | Validation | a location before 1:1 |
| 2640 | CoercionException | Validation, ClientSafe | an input value its type rejects |
| 2641 | CoercionException | Validation, ClientSafe | a result its type cannot serialize |
| 2642 | CoercionException | Validation, ClientSafe | null for a non-null field |
| 2650 | ExecutionException | Runtime | a batch function returned no array |
| 2680 | UnsupportedRequestException | Validation | a request the normalizer does not claim |
| 2690 | ConfigurationException | Configuration | a setting out of range |

## 10. DataLoader and the Queue

`load(key)` queues a key unless known and returns a Deferred; the first
Deferred of the loader to run fetches every queued key, in chunks of
`maxBatchSize`; `loadMany()`, `prime()`, `clear()`, `clearAll()`,
`dispatch()`, `pending()`. Keys follow PHP array keys. The executor's
queue is per execution; `Pending` reactions are queue jobs (ADR-006).

## 11. ARFA 1.3 and Spec V4.3.3

| Rule | How |
|---|---|
| P1 immutable state | types, definitions, the operation model, errors, results and limits are final readonly |
| P2 flow | validate → coerce → resolve → complete; Deferred values compose through Pending |
| P4 protocol agnosticism | no parser, no HTTP in the engine; the router through `Integration\` only |
| P5 observability | coded exceptions; every field error reaches `onError` with its path |
| E-003 pure enums | OperationType, ScalarTypeName, Undefined and Bubble are pure; GqlCode is backed for `getCode()` |
| §13, §17, §29, §30, §32 | checked by the conformance suite and the gates (ADR-003) |

## 12. File Inventory

| Directory | Files |
|---|---|
| src/Contract | 9 |
| src/Core/DataLoader | 1 |
| src/Core/Definition | 4 |
| src/Enum | 2 |
| src/Core/Error | 2 |
| src/Exception | 8 |
| src/Core/Execution | 14 |
| src/Integration | 1 |
| src/Core/Language | 10 |
| src/Core/Schema | 4 |
| src/Core/Type | 11 |
| src/Core/Validation | 9 |
| tests/Unit | 21 |
| tests/Integration | 1 |
| tests/Conformance | 2 |
| tests/Support | 2 |
