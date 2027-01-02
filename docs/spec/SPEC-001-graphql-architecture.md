# SPEC-001: KaririCode\GraphQL 6.0

- **Version:** 6.1.1 (first written for 6.0.0)
- **Standards:** KaririCode Specification 4.11.0; ARFA 1.3 level 1 (Core); OWASP ASVS 5.0 level 2; GraphQL October 2021
- **Error code block:** GQL 2600–2699 (ADR-004, ADR-009)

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
│   ├── Error/     GraphQLError, ValuePrinter; ErrorText, ErrorList (internal)
│   ├── Execution/ Executor, ExecutionLimits, ExecutionResult, ResolveInfo, Deferred, FieldCollector, ValueCoercer,
│   │              VariableValues; Run, FieldArguments, LiteralCoercer, Pending, Queue, Position, Scope, Bubble (internal)
│   ├── Language/  Operation, Field, InlineFragment, Directive, Variable, EnumLiteral, VariableDefinition, Location, Selection, Name
│   ├── Schema/    Schema, TypeCollector, SchemaValidator, TypeComparator
│   ├── Type/      ScalarType, EnumType, ObjectType, InterfaceType, UnionType, InputObjectType, ListType, NonNullType;
│   │              Scalars, Members, Notation
│   └── Validation/ OperationValidator, LimitChecker, SelectionValidator, ValueValidator, VariableValidator, MergeChecker,
│                  Duplicates, Context, VariableUsage; Allowance (internal)
├── Enum/          OperationType, ScalarTypeName, SchemaElement, DocumentElement
├── Exception/     GqlCode, the marker GraphQLException, the interfaces SchemaException, InvalidOperationException and
│                  CoercionException, and 21 final exceptions, one per code (ADR-009)
└── Integration/   GraphQLNormalizer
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
| Resolver | `resolve($source, $arguments, $context, $info)`, called with named arguments | application classes |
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

1. `LimitChecker`: field depth ≤ `maxDepth` (root fields are level 1,
   inline fragments add none), selections (fields and inline fragments) ≤
   `maxFields`, values in arguments, directives and variable defaults ≤
   `maxValues`, inline fragments on one path ≤ 2 × `maxDepth`, argument
   values and variable defaults ≤ 512 levels, wrappers of a variable type
   ≤ 32, characters of each name ≤ `maxNameLength` (ADR-011); on failure,
   only these errors.
2. Subscriptions are rejected; the root type of the operation must exist.
3. `VariableValidator::definitions`, `SelectionValidator` (with
   `ValueValidator`, and `MergeChecker` once per selection set of a
   field), `VariableValidator::usages`;
   any error → `ExecutionResult::rejected` (no `data`).
4. `ValueCoercer::variables` (§6.1.2): defaults, required variables,
   input coercion; any error → rejected with `BAD_USER_INPUT`.
5. `Run::execute`: root fields collected (`FieldCollector`, §6.3.2),
   executed in order (serially for mutations); each field: arguments
   coerced (§6.4.1) once per execution, or again for each object when a
   scalar built an object or a resource (ADR-011), resolver called (closure, `Resolver`, or the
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
| Object | `isTypeOf` checked when set; sub-selections of all merged fields collected and executed; a `stdClass` when `@skip` and `@include` leave no field |
| Interface, Union | `resolveType`, else the possible types' `isTypeOf`, else `__typename` of the value; must be a possible object type |

A failure at a position is reported once (masked unless ClientSafe,
ADR-005) and the position becomes null; a non-null position passes the
null to its parent (`Bubble`), up to `data`.

## 7. Coercion

| Input | Variables (JSON values) | Literals |
|---|---|---|
| NonNull | null rejected | null rejected; a variable passes its value |
| List | a non-list is a list of one | a non-list is a list of one; an absent variable in an item is null, and a null in a list of non-null items is rejected |
| Input object | a map; unknown fields rejected; defaults; required fields | the same; absent variables leave the field to its default |
| Enum | a name string | an `EnumLiteral` |
| Scalar | `parseValue()` | `parseValue()`; an `EnumLiteral` is rejected |

Built-in scalars (`Core\Type\Scalars`): Int is 32-bit; results accept what
converts without loss (an integral float, an integer string, a boolean
for Int), inputs only their own kind (an integral float for Int, an
integer for ID).

A refused input is an `InvalidInputValueException` built where its rule
breaks: a value inside a variable or literal names the printed value and,
inside a variable, its path (`1.5 at "input.size"; …`); a variable or an
argument wraps it as its previous exception (`Variable "$id" got invalid
value …`). Its client message keeps the graphql-js wording; its
`getMessage()` names the rule without the value, which stays in `$value`
(ADR-009). A refused result is an `InvalidOutputValueException`, which names
the type of the value, never the value. A custom scalar throws
`notRepresentable()` of either class, or any exception: one that is not
`ClientSafe` reaches the client as `Expected type "<scalar>".`.

## 8. Errors in Responses

| `extensions.code` | Source |
|---|---|
| `GRAPHQL_VALIDATION_FAILED` | LimitChecker, OperationValidator |
| `BAD_USER_INPUT` | variable coercion; argument coercion at run time |
| `INTERNAL_SERVER_ERROR` | masked exceptions, output coercion, null for non-null |
| application-defined | `ClientSafe::extensions()` |

Responses: `errors` first when present, then `data` when executed.
`locations` come from `Field::$location`; `path` lists keys and indexes.

A message cuts each name of the request at 64 characters and ends at 1024; a
`path` cuts each key at 64. A response lists its first 100 errors, then one
entry that says there are more, with the code of the first one left out
(ADR-012).

## 9. Exceptions

One final class per code, built only by its named constructors, which take
no text (Specification 4.8.1 §8.4, ADR-009). The family follows who fixes
the failure.

| Code | Class | Interface | Family | Meaning |
|---|---|---|---|---|
| 2601 | InvalidTypeSystemNameException | SchemaException | Configuration | a name of the schema outside the syntax |
| 2602 | ReservedTypeSystemNameException | SchemaException | Configuration | a name starting with "__", an enum value true, false or null |
| 2603 | DuplicateTypeException | SchemaException | Configuration | two types of one name |
| 2604 | UnknownTypeException | SchemaException | Configuration | a reference to a type the schema lacks |
| 2605 | DuplicateMemberException | SchemaException | Configuration | a field, argument, value, member or interface given twice |
| 2606 | EmptyTypeException | SchemaException | Configuration | a type without fields, members or values |
| 2607 | NotAnOutputTypeException | SchemaException | Configuration | a field of an input type |
| 2608 | NotAnInputTypeException | SchemaException | Configuration | an argument or input field of an output type |
| 2609 | InvalidUnionMemberException | SchemaException | Configuration | a union member that is no object type |
| 2610 | InvalidInterfaceException | SchemaException | Configuration | an implemented type that is no interface |
| 2611 | InvalidImplementationException | SchemaException | Configuration | an interface implemented against §3.6.1 |
| 2612 | NestedNonNullException | SchemaException | Configuration | a non-null type around a non-null type |
| 2630 | InvalidDocumentNameException | InvalidOperationException | Protocol | a name of the document outside the syntax |
| 2631 | EmptySelectionSetException | InvalidOperationException | Protocol | an empty selection set |
| 2632 | InvalidLocationException | InvalidOperationException | Configuration | a location before 1:1 |
| 2640 | InvalidInputValueException | CoercionException (ClientSafe) | Validation | an input value its type rejects |
| 2641 | InvalidOutputValueException | CoercionException (ClientSafe) | Configuration | a result its type cannot serialize |
| 2642 | NullForNonNullFieldException | CoercionException (ClientSafe) | Configuration | null for a non-null field |
| 2650 | InvalidBatchResultException | — | Configuration | a batch function returned no array |
| 2680 | UnsupportedRequestException | — | Configuration | a request the normalizer does not claim |
| 2690 | InvalidSettingException | — | Configuration | a setting below 1 |

## 10. DataLoader and the Queue

`load(key)` queues a key unless known and returns a Deferred; the first
Deferred of the loader to run fetches every queued key, in chunks of
`maxBatchSize`; `loadMany()`, `prime()`, `clear()`, `clearAll()`,
`dispatch()`, `pending()`. Keys follow PHP array keys. The executor's
queue is per execution; `Pending` reactions are queue jobs (ADR-006).

## 11. ARFA 1.3 and Specification 4.8.1

| Rule | How |
|---|---|
| P1 immutable state | types, definitions, the operation model, errors, results and limits are final readonly |
| P2 flow | validate → coerce → resolve → complete; Deferred values compose through Pending |
| P4 protocol agnosticism | no parser, no HTTP in the engine; the router through `Integration\` only |
| P5 observability | coded exceptions; every field error reaches `onError` with its path |
| E-003 pure enums | OperationType, ScalarTypeName, SchemaElement, DocumentElement, Undefined and Bubble are pure; GqlCode is backed for `getCode()` |
| §8.4, E-047, E-073 to E-076 | one final class per code, named constructors without text, typed data for client input (ADR-009) |
| §13.4, E-078 | instruction lanes `graphql-query` and `graphql-input` within 1% of their baseline (ADR-010) |
| §13, §17, §19.8, §29, §30, §32 | checked by the conformance suite and the gates (ADR-003) |

## 12. File Inventory

| Directory | Files |
|---|---|
| src/Contract | 9 |
| src/Core/DataLoader | 1 |
| src/Core/Definition | 4 |
| src/Enum | 4 |
| src/Core/Error | 4 |
| src/Exception | 26 |
| src/Core/Execution | 16 |
| src/Integration | 1 |
| src/Core/Language | 10 |
| src/Core/Schema | 4 |
| src/Core/Type | 11 |
| src/Core/Validation | 10 |
| tests/Unit | 20 |
| tests/Integration | 1 |
| tests/Conformance | 6 |
| tests/Support | 2 |
