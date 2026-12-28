<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Validation;
use KaririCode\GraphQL\Contract\ClientSafe;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Enum\SchemaElement;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Exception\DuplicateMemberException;
use KaririCode\GraphQL\Exception\DuplicateTypeException;
use KaririCode\GraphQL\Exception\EmptySelectionSetException;
use KaririCode\GraphQL\Exception\EmptyTypeException;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\GraphQLException;
use KaririCode\GraphQL\Exception\InvalidBatchResultException;
use KaririCode\GraphQL\Exception\InvalidDocumentNameException;
use KaririCode\GraphQL\Exception\InvalidImplementationException;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Exception\InvalidInterfaceException;
use KaririCode\GraphQL\Exception\InvalidLocationException;
use KaririCode\GraphQL\Exception\InvalidOperationException;
use KaririCode\GraphQL\Exception\InvalidOutputValueException;
use KaririCode\GraphQL\Exception\InvalidSettingException;
use KaririCode\GraphQL\Exception\InvalidTypeSystemNameException;
use KaririCode\GraphQL\Exception\InvalidUnionMemberException;
use KaririCode\GraphQL\Exception\NestedNonNullException;
use KaririCode\GraphQL\Exception\NotAnInputTypeException;
use KaririCode\GraphQL\Exception\NotAnOutputTypeException;
use KaririCode\GraphQL\Exception\NullForNonNullFieldException;
use KaririCode\GraphQL\Exception\ReservedTypeSystemNameException;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Exception\UnknownTypeException;
use KaririCode\GraphQL\Exception\UnsupportedRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, family,
 * message and typed data (Specification 4.8.1 §8.4, ADR-009); the client
 * messages of the coercion failures, worded as graphql-js words them; the
 * refused value kept out of every message (E-047).
 */
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): GraphQLException, GqlCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'InvalidTypeSystemNameException::notAName' => [static fn(): GraphQLException => InvalidTypeSystemNameException::notAName(element: SchemaElement::Field, name: 'my-id'), GqlCode::InvalidTypeSystemName, Configuration::class, '[GQL_2601] Field name "my-id" is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => SchemaElement::Field, 'name' => 'my-id']];
        yield 'ReservedTypeSystemNameException::introspectionPrefix' => [static fn(): GraphQLException => ReservedTypeSystemNameException::introspectionPrefix(element: SchemaElement::ObjectType, name: '__Query'), GqlCode::ReservedTypeSystemName, Configuration::class, '[GQL_2602] Type name "__Query" is reserved: names starting with "__" belong to introspection.', ['element' => SchemaElement::ObjectType, 'name' => '__Query']];
        yield 'ReservedTypeSystemNameException::literalEnumValue' => [static fn(): GraphQLException => ReservedTypeSystemNameException::literalEnumValue('true'), GqlCode::ReservedTypeSystemName, Configuration::class, '[GQL_2602] Enum value name "true" is reserved: enum values cannot be true, false or null.', ['element' => SchemaElement::EnumValue, 'name' => 'true']];
        yield 'DuplicateTypeException::definedTwice' => [static fn(): GraphQLException => DuplicateTypeException::definedTwice('User'), GqlCode::DuplicateType, Configuration::class, '[GQL_2603] Type "User" is defined more than once.', ['typeName' => 'User']];
        yield 'UnknownTypeException::referencedBy' => [static fn(): GraphQLException => UnknownTypeException::referencedBy(typeName: 'Usr', coordinate: 'Query.user'), GqlCode::UnknownType, Configuration::class, '[GQL_2604] Type "Usr" referenced by "Query.user" is not defined in the schema.', ['typeName' => 'Usr', 'coordinate' => 'Query.user']];
        yield 'UnknownTypeException::notInSchema' => [static fn(): GraphQLException => UnknownTypeException::notInSchema('Usr'), GqlCode::UnknownType, Configuration::class, '[GQL_2604] Type "Usr" is not defined in the schema.', ['typeName' => 'Usr', 'coordinate' => '']];
        yield 'DuplicateMemberException::of' => [static fn(): GraphQLException => DuplicateMemberException::of(element: SchemaElement::EnumValue, owner: 'Color', name: 'RED'), GqlCode::DuplicateMember, Configuration::class, '[GQL_2605] Enum value "RED" is defined more than once in "Color".', ['element' => SchemaElement::EnumValue, 'owner' => 'Color', 'name' => 'RED']];
        yield 'EmptyTypeException::of' => [static fn(): GraphQLException => EmptyTypeException::of(element: SchemaElement::UnionType, typeName: 'SearchResult'), GqlCode::EmptyType, Configuration::class, '[GQL_2606] Union "SearchResult" must define at least one member type.', ['element' => SchemaElement::UnionType, 'typeName' => 'SearchResult']];
        yield 'NotAnOutputTypeException::at' => [static fn(): GraphQLException => NotAnOutputTypeException::at(coordinate: 'User.author', typeName: 'AuthorInput'), GqlCode::NotAnOutputType, Configuration::class, '[GQL_2607] The type of "User.author" must be an output type; "AuthorInput" is an input object.', ['coordinate' => 'User.author', 'typeName' => 'AuthorInput']];
        yield 'NotAnInputTypeException::at' => [static fn(): GraphQLException => NotAnInputTypeException::at(coordinate: 'Query.user(filter:)', typeName: 'User'), GqlCode::NotAnInputType, Configuration::class, '[GQL_2608] The type of "Query.user(filter:)" must be an input type; "User" is an object, interface or union.', ['coordinate' => 'Query.user(filter:)', 'typeName' => 'User']];
        yield 'InvalidUnionMemberException::notAnObject' => [static fn(): GraphQLException => InvalidUnionMemberException::notAnObject(union: 'SearchResult', member: 'Node'), GqlCode::InvalidUnionMember, Configuration::class, '[GQL_2609] Union "SearchResult" can only include object types; "Node" is not one.', ['union' => 'SearchResult', 'member' => 'Node']];
        yield 'InvalidInterfaceException::notAnInterface' => [static fn(): GraphQLException => InvalidInterfaceException::notAnInterface(typeName: 'User', interface: 'Post'), GqlCode::InvalidInterface, Configuration::class, '[GQL_2610] Type "User" can only implement interfaces; "Post" is not one.', ['typeName' => 'User', 'interface' => 'Post']];
        yield 'InvalidImplementationException::fieldMissing' => [static fn(): GraphQLException => InvalidImplementationException::fieldMissing(coordinate: 'User.id', interface: 'Node'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Field "User.id" is missing, but interface "Node" defines it.', ['coordinate' => 'User.id', 'interface' => 'Node', 'actual' => '', 'expected' => '']];
        yield 'InvalidImplementationException::fieldTypeMismatch' => [static fn(): GraphQLException => InvalidImplementationException::fieldTypeMismatch(coordinate: 'User.id', interface: 'Node', actual: 'ID', expected: 'ID!'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Field "User.id" returns "ID", not "ID!" or a subtype of it, as interface "Node" requires.', ['coordinate' => 'User.id', 'interface' => 'Node', 'actual' => 'ID', 'expected' => 'ID!']];
        yield 'InvalidImplementationException::argumentMissing' => [static fn(): GraphQLException => InvalidImplementationException::argumentMissing(coordinate: 'User.posts(first:)', interface: 'Author'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Argument "User.posts(first:)" is missing, but interface "Author" defines it.', ['coordinate' => 'User.posts(first:)', 'interface' => 'Author']];
        yield 'InvalidImplementationException::argumentTypeMismatch' => [static fn(): GraphQLException => InvalidImplementationException::argumentTypeMismatch(coordinate: 'User.posts(first:)', interface: 'Author', actual: 'String', expected: 'Int'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Argument "User.posts(first:)" takes "String", not "Int", as interface "Author" requires.', ['coordinate' => 'User.posts(first:)', 'interface' => 'Author', 'actual' => 'String', 'expected' => 'Int']];
        yield 'InvalidImplementationException::requiredArgumentAdded' => [static fn(): GraphQLException => InvalidImplementationException::requiredArgumentAdded(coordinate: 'User.posts(locale:)', interface: 'Author'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Argument "User.posts(locale:)" is required, but interface "Author" does not define it.', ['coordinate' => 'User.posts(locale:)', 'interface' => 'Author']];
        yield 'NestedNonNullException::wrapped' => [static fn(): GraphQLException => NestedNonNullException::wrapped(), GqlCode::NestedNonNull, Configuration::class, '[GQL_2612] A non-null type cannot wrap another non-null type.', []];
        yield 'InvalidDocumentNameException::notAName' => [static fn(): GraphQLException => InvalidDocumentNameException::notAName(element: DocumentElement::Alias, name: '1st'), GqlCode::InvalidDocumentName, Protocol::class, '[GQL_2630] Alias name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".', ['element' => DocumentElement::Alias, 'name' => '1st']];
        yield 'EmptySelectionSetException::ofOperation' => [static fn(): GraphQLException => EmptySelectionSetException::ofOperation(), GqlCode::EmptySelectionSet, Protocol::class, '[GQL_2631] The selection set of the operation is empty; GraphQL requires at least one selection.', ['field' => '']];
        yield 'EmptySelectionSetException::ofInlineFragment' => [static fn(): GraphQLException => EmptySelectionSetException::ofInlineFragment(), GqlCode::EmptySelectionSet, Protocol::class, '[GQL_2631] The selection set of an inline fragment is empty; GraphQL requires at least one selection.', ['field' => '']];
        yield 'EmptySelectionSetException::ofField' => [static fn(): GraphQLException => EmptySelectionSetException::ofField('author'), GqlCode::EmptySelectionSet, Protocol::class, '[GQL_2631] The selection set of a field is empty; GraphQL requires at least one selection.', ['field' => 'author']];
        yield 'InvalidLocationException::belowOne' => [static fn(): GraphQLException => InvalidLocationException::belowOne(line: 0, column: 7), GqlCode::InvalidLocation, Configuration::class, '[GQL_2632] The lines and columns of a source location start at 1.', ['locationLine' => 0, 'locationColumn' => 7]];
        yield 'InvalidInputValueException::variableNotProvided' => [static fn(): GraphQLException => InvalidInputValueException::variableNotProvided(variable: 'id', type: 'ID!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] A variable of required type "ID!" was not provided.', ['variable' => 'id', 'type' => 'ID!']];
        yield 'InvalidInputValueException::variableInvalid' => [static fn(): GraphQLException => InvalidInputValueException::variableInvalid(variable: 'id', previous: InvalidInputValueException::notAnInteger(1.5)), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] A variable got an invalid value.', ['variable' => 'id', 'value' => null]];
        yield 'InvalidInputValueException::argumentNotProvided' => [static fn(): GraphQLException => InvalidInputValueException::argumentNotProvided(argument: 'id', type: 'ID!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Argument "id" of required type "ID!" was not provided.', ['argument' => 'id', 'type' => 'ID!']];
        yield 'InvalidInputValueException::argumentInvalid' => [static fn(): GraphQLException => InvalidInputValueException::argumentInvalid(argument: 'first', previous: InvalidInputValueException::notAnInteger('ten')), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Argument "first" has an invalid value.', ['argument' => 'first']];
        yield 'InvalidInputValueException::argumentNull' => [static fn(): GraphQLException => InvalidInputValueException::argumentNull(argument: 'id', type: 'ID!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Argument "id" of non-null type "ID!" must not be null.', ['argument' => 'id', 'type' => 'ID!']];
        yield 'InvalidInputValueException::nullForNonNull' => [static fn(): GraphQLException => InvalidInputValueException::nullForNonNull(value: null, path: 'input.name', type: 'String!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Expected non-nullable type "String!" not to be null.', ['type' => 'String!', 'path' => 'input.name', 'value' => null]];
        yield 'InvalidInputValueException::notAnEnumLiteral' => [static fn(): GraphQLException => InvalidInputValueException::notAnEnumLiteral(value: 'RED', type: 'Color'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Enum "Color" cannot represent non-enum value.', ['type' => 'Color', 'value' => 'RED']];
        yield 'InvalidInputValueException::unexpectedEnumLiteral' => [static fn(): GraphQLException => InvalidInputValueException::unexpectedEnumLiteral(value: 'RED', type: 'Int'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] An enum literal was given where type "Int" expects another value.', ['type' => 'Int', 'value' => 'RED']];
        yield 'InvalidInputValueException::notAnInputType' => [static fn(): GraphQLException => InvalidInputValueException::notAnInputType(value: 1, path: 'user', type: 'User'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Expected an input type, found User.', ['type' => 'User', 'path' => 'user', 'value' => 1]];
        yield 'InvalidInputValueException::notAnObject' => [static fn(): GraphQLException => InvalidInputValueException::notAnObject(value: [1, 2], path: 'input.tags', type: 'TagInput'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Expected type "TagInput" to be an object.', ['type' => 'TagInput', 'path' => 'input.tags', 'value' => [1, 2]]];
        yield 'InvalidInputValueException::undefinedField' => [static fn(): GraphQLException => InvalidInputValueException::undefinedField(value: ['nmae' => 'Ana'], path: 'input', field: 'nmae', type: 'UserInput'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] The value names a field that type "UserInput" does not define.', ['field' => 'nmae', 'type' => 'UserInput', 'path' => 'input', 'value' => ['nmae' => 'Ana']]];
        yield 'InvalidInputValueException::fieldNotProvided' => [static fn(): GraphQLException => InvalidInputValueException::fieldNotProvided(value: ['age' => 3], path: 'input', field: 'name', type: 'String!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Field "name" of required type "String!" was not provided.', ['field' => 'name', 'type' => 'String!', 'path' => 'input']];
        yield 'InvalidInputValueException::fieldNull' => [static fn(): GraphQLException => InvalidInputValueException::fieldNull(value: ['name' => null], field: 'name', type: 'String!'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Field "name" of non-null type "String!" must not be null.', ['field' => 'name', 'type' => 'String!', 'path' => '']];
        yield 'InvalidInputValueException::notParsed' => [static fn(): GraphQLException => InvalidInputValueException::notParsed(value: 'x', path: 'ids[2]', type: 'Date', previous: new \RuntimeException('bad date')), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Leaf type "Date" refused the value.', ['type' => 'Date', 'path' => 'ids[2]', 'value' => 'x']];
        yield 'InvalidInputValueException::notAnInteger' => [static fn(): GraphQLException => InvalidInputValueException::notAnInteger(1.5), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Int cannot represent a non-integer value.', ['type' => 'Int', 'value' => 1.5]];
        yield 'InvalidInputValueException::outside32Bits' => [static fn(): GraphQLException => InvalidInputValueException::outside32Bits(2_147_483_648), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Int cannot represent a value outside the signed 32-bit range.', ['type' => 'Int', 'value' => 2_147_483_648]];
        yield 'InvalidInputValueException::notAFloat' => [static fn(): GraphQLException => InvalidInputValueException::notAFloat('x'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Float cannot represent a non-numeric value.', ['type' => 'Float', 'value' => 'x']];
        yield 'InvalidInputValueException::notAString' => [static fn(): GraphQLException => InvalidInputValueException::notAString(7), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] String cannot represent a non-string value.', ['type' => 'String', 'value' => 7]];
        yield 'InvalidInputValueException::notABoolean' => [static fn(): GraphQLException => InvalidInputValueException::notABoolean('yes'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Boolean cannot represent a non-boolean value.', ['type' => 'Boolean', 'value' => 'yes']];
        yield 'InvalidInputValueException::notRepresentable' => [static fn(): GraphQLException => InvalidInputValueException::notRepresentable(value: true, type: 'ID'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] Scalar "ID" cannot represent the value.', ['type' => 'ID', 'value' => true]];
        yield 'InvalidInputValueException::notAnEnumValue' => [static fn(): GraphQLException => InvalidInputValueException::notAnEnumValue(value: 'PURPLE', type: 'Color'), GqlCode::InvalidInputValue, Validation::class, '[GQL_2640] The value does not exist in enum "Color".', ['type' => 'Color', 'value' => 'PURPLE']];
        yield 'InvalidOutputValueException::notCompletable' => [static fn(): GraphQLException => InvalidOutputValueException::notCompletable(field: 'Query.filter', type: 'FilterInput'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Field Query.filter has a type the executor cannot complete.', ['field' => 'Query.filter', 'type' => 'FilterInput']];
        yield 'InvalidOutputValueException::notIterable' => [static fn(): GraphQLException => InvalidOutputValueException::notIterable(field: 'User.tags', value: 'a,b'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Expected an iterable for the list field User.tags, got string.', ['field' => 'User.tags', 'value' => 'a,b']];
        yield 'InvalidOutputValueException::notOfObjectType' => [static fn(): GraphQLException => InvalidOutputValueException::notOfObjectType(field: 'Query.me', type: 'User', value: 7), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Expected a value of type "User" for the field Query.me.', ['field' => 'Query.me', 'type' => 'User', 'value' => 7]];
        yield 'InvalidOutputValueException::unresolvedAbstractType' => [static fn(): GraphQLException => InvalidOutputValueException::unresolvedAbstractType(field: 'Query.node', type: 'Node', value: 1), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Abstract type "Node" must resolve to one of its object types for the field Query.node.', ['field' => 'Query.node', 'type' => 'Node', 'value' => 1]];
        yield 'InvalidOutputValueException::notAnInteger' => [static fn(): GraphQLException => InvalidOutputValueException::notAnInteger('abc'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Int cannot represent a non-integer value of type string.', ['type' => 'Int', 'value' => 'abc']];
        yield 'InvalidOutputValueException::outside32Bits' => [static fn(): GraphQLException => InvalidOutputValueException::outside32Bits(2_147_483_648), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Int cannot represent a value outside the signed 32-bit range.', ['type' => 'Int', 'value' => 2_147_483_648]];
        yield 'InvalidOutputValueException::notAFloat' => [static fn(): GraphQLException => InvalidOutputValueException::notAFloat('x'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Float cannot represent a non-numeric value of type string.', ['type' => 'Float', 'value' => 'x']];
        yield 'InvalidOutputValueException::notAString' => [static fn(): GraphQLException => InvalidOutputValueException::notAString([]), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] String cannot represent a value of type array.', ['type' => 'String', 'value' => []]];
        yield 'InvalidOutputValueException::notABoolean' => [static fn(): GraphQLException => InvalidOutputValueException::notABoolean('yes'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Boolean cannot represent a non-boolean value of type string.', ['type' => 'Boolean', 'value' => 'yes']];
        yield 'InvalidOutputValueException::notRepresentable' => [static fn(): GraphQLException => InvalidOutputValueException::notRepresentable(value: 1.5, type: 'ID'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] ID cannot represent a value of type float.', ['type' => 'ID', 'value' => 1.5]];
        yield 'InvalidOutputValueException::notAnEnumValue' => [static fn(): GraphQLException => InvalidOutputValueException::notAnEnumValue(value: 'x', type: 'Color'), GqlCode::InvalidOutputValue, Configuration::class, '[GQL_2641] Enum "Color" cannot represent a value of type string.', ['type' => 'Color', 'value' => 'x']];
        yield 'NullForNonNullFieldException::nullReturned' => [static fn(): GraphQLException => NullForNonNullFieldException::nullReturned('User.name'), GqlCode::NullForNonNullField, Configuration::class, '[GQL_2642] Cannot return null for non-nullable field User.name.', ['field' => 'User.name']];
        yield 'InvalidBatchResultException::notAnArray' => [static fn(): GraphQLException => InvalidBatchResultException::notAnArray('string'), GqlCode::InvalidBatchResult, Configuration::class, '[GQL_2650] A DataLoader batch function returned string; it must return an array keyed by the requested keys.', ['type' => 'string']];
        yield 'UnsupportedRequestException::notAGraphQLRequest' => [static fn(): GraphQLException => UnsupportedRequestException::notAGraphQLRequest(), GqlCode::UnsupportedRequest, Configuration::class, '[GQL_2680] The request is not a PSR-7 server request carrying a parsed operation, or it sends a mutation without POST.', []];
        yield 'InvalidSettingException::maxBatchSizeBelowOne' => [static fn(): GraphQLException => InvalidSettingException::maxBatchSizeBelowOne(0), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid DataLoader setting: maxBatchSize must be at least 1.', ['value' => 0]];
        yield 'InvalidSettingException::maxDepthBelowOne' => [static fn(): GraphQLException => InvalidSettingException::maxDepthBelowOne(-1), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid ExecutionLimits setting: maxDepth must be at least 1.', ['value' => -1]];
        yield 'InvalidSettingException::maxFieldsBelowOne' => [static fn(): GraphQLException => InvalidSettingException::maxFieldsBelowOne(0), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid ExecutionLimits setting: maxFields must be at least 1.', ['value' => 0]];
        yield 'InvalidSettingException::maxValuesBelowOne' => [static fn(): GraphQLException => InvalidSettingException::maxValuesBelowOne(0), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid ExecutionLimits setting: maxValues must be at least 1.', ['value' => 0]];
        yield 'InvalidSettingException::maxNameLengthBelowOne' => [static fn(): GraphQLException => InvalidSettingException::maxNameLengthBelowOne(0), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid ExecutionLimits setting: maxNameLength must be at least 1.', ['value' => 0]];
    }

    /**
     * @param \Closure(): GraphQLException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, GqlCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }

    /** @return iterable<string, array{\Closure(): InvalidInputValueException, string}> */
    public static function clientMessages(): iterable
    {
        yield 'InvalidInputValueException::variableNotProvided' => [static fn(): InvalidInputValueException => InvalidInputValueException::variableNotProvided(variable: 'id', type: 'ID!'), 'Variable "$id" of required type "ID!" was not provided.'];
        yield 'InvalidInputValueException::variableInvalid' => [static fn(): InvalidInputValueException => InvalidInputValueException::variableInvalid(variable: 'id', previous: InvalidInputValueException::notParsed(value: 1.5, path: 'id', type: 'Int', previous: InvalidInputValueException::notAnInteger(1.5))), 'Variable "$id" got invalid value 1.5; Int cannot represent non-integer value: 1.5'];
        yield 'InvalidInputValueException::argumentNotProvided' => [static fn(): InvalidInputValueException => InvalidInputValueException::argumentNotProvided(argument: 'id', type: 'ID!'), 'Argument "id" of required type "ID!" was not provided.'];
        yield 'InvalidInputValueException::argumentInvalid' => [static fn(): InvalidInputValueException => InvalidInputValueException::argumentInvalid(argument: 'first', previous: InvalidInputValueException::notParsed(value: 'ten', path: '', type: 'Int', previous: InvalidInputValueException::notAnInteger('ten'))), 'Argument "first" has invalid value "ten"; Int cannot represent non-integer value: "ten"'];
        yield 'InvalidInputValueException::argumentNull' => [static fn(): InvalidInputValueException => InvalidInputValueException::argumentNull(argument: 'id', type: 'ID!'), 'Argument "id" of non-null type "ID!" must not be null.'];
        yield 'InvalidInputValueException::nullForNonNull' => [static fn(): InvalidInputValueException => InvalidInputValueException::nullForNonNull(value: null, path: 'input.name', type: 'String!'), 'null at "input.name"; Expected non-nullable type "String!" not to be null.'];
        yield 'InvalidInputValueException::notAnEnumLiteral' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAnEnumLiteral(value: 'RED', type: 'Color'), '"RED"; Enum "Color" cannot represent non-enum value.'];
        yield 'InvalidInputValueException::unexpectedEnumLiteral' => [static fn(): InvalidInputValueException => InvalidInputValueException::unexpectedEnumLiteral(value: new EnumLiteral('RED'), type: 'Int'), 'RED; Expected type "Int".'];
        yield 'InvalidInputValueException::notAnInputType' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAnInputType(value: 1, path: 'user', type: 'User'), '1; Expected an input type, found User.'];
        yield 'InvalidInputValueException::notAnObject' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAnObject(value: [1, 2], path: 'input.tags', type: 'TagInput'), '[1, 2] at "input.tags"; Expected type "TagInput" to be an object.'];
        yield 'InvalidInputValueException::undefinedField' => [static fn(): InvalidInputValueException => InvalidInputValueException::undefinedField(value: ['nmae' => 'Ana'], path: 'input', field: 'nmae', type: 'UserInput'), '{nmae: "Ana"}; Field "nmae" is not defined by type "UserInput".'];
        yield 'InvalidInputValueException::fieldNotProvided' => [static fn(): InvalidInputValueException => InvalidInputValueException::fieldNotProvided(value: ['age' => 3], path: 'input', field: 'name', type: 'String!'), '{age: 3}; Field "name" of required type "String!" was not provided.'];
        yield 'InvalidInputValueException::fieldNull' => [static fn(): InvalidInputValueException => InvalidInputValueException::fieldNull(value: ['name' => null], field: 'name', type: 'String!'), '{name: null}; Field "name" of non-null type "String!" must not be null.'];
        yield 'InvalidInputValueException::notParsed' => [static fn(): InvalidInputValueException => InvalidInputValueException::notParsed(value: 'x', path: 'ids[2]', type: 'Date', previous: new \RuntimeException('bad date')), '"x" at "ids[2]"; Expected type "Date".'];
        yield 'InvalidInputValueException::notParsed, ClientSafe' => [static fn(): InvalidInputValueException => InvalidInputValueException::notParsed(value: 'x', path: '', type: 'Date', previous: InvalidInputValueException::notRepresentable(value: 'x', type: 'Date')), '"x"; Date cannot represent value: "x"'];
        yield 'InvalidInputValueException::notAnInteger' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAnInteger(1.5), 'Int cannot represent non-integer value: 1.5'];
        yield 'InvalidInputValueException::outside32Bits' => [static fn(): InvalidInputValueException => InvalidInputValueException::outside32Bits(2_147_483_648), 'Int cannot represent non 32-bit signed integer value: 2147483648'];
        yield 'InvalidInputValueException::notAFloat' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAFloat('x'), 'Float cannot represent non numeric value: "x"'];
        yield 'InvalidInputValueException::notAString' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAString(7), 'String cannot represent a non string value: 7'];
        yield 'InvalidInputValueException::notABoolean' => [static fn(): InvalidInputValueException => InvalidInputValueException::notABoolean('yes'), 'Boolean cannot represent a non boolean value: "yes"'];
        yield 'InvalidInputValueException::notRepresentable' => [static fn(): InvalidInputValueException => InvalidInputValueException::notRepresentable(value: true, type: 'ID'), 'ID cannot represent value: true'];
        yield 'InvalidInputValueException::notAnEnumValue' => [static fn(): InvalidInputValueException => InvalidInputValueException::notAnEnumValue(value: 'PURPLE', type: 'Color'), 'Value "PURPLE" does not exist in "Color" enum.'];
    }

    /** @param \Closure(): InvalidInputValueException $build */
    #[Test]
    #[DataProvider('clientMessages')]
    public function anInputFailureTellsTheClientWhatGraphqlJsWouldSay(\Closure $build, string $clientMessage): void
    {
        $exception = $build();

        self::assertSame($clientMessage, $exception->clientMessage());
        self::assertSame(['code' => 'BAD_USER_INPUT'], $exception->extensions());
    }

    #[Test]
    public function anOutputFailureTellsTheClientItsMessageWithoutTheCode(): void
    {
        $output = InvalidOutputValueException::notAString([]);
        $null = NullForNonNullFieldException::nullReturned('User.name');

        self::assertSame('String cannot represent a value of type array.', $output->clientMessage());
        self::assertSame(['code' => 'INTERNAL_SERVER_ERROR'], $output->extensions());
        self::assertSame('Cannot return null for non-nullable field User.name.', $null->clientMessage());
        self::assertSame(['code' => 'INTERNAL_SERVER_ERROR'], $null->extensions());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedValueStaysOutOfEveryMessage(): void
    {
        $typed = 'what-the-client-typed';
        $failures = [
            InvalidInputValueException::notAnInteger($typed),
            InvalidInputValueException::notAString([$typed]),
            InvalidInputValueException::notRepresentable(value: $typed, type: 'Date'),
            InvalidInputValueException::notAnEnumValue(value: $typed, type: 'Color'),
            InvalidInputValueException::undefinedField(value: [$typed => 1], path: 'input', field: $typed, type: 'UserInput'),
            InvalidInputValueException::notParsed(value: $typed, path: 'input.code', type: 'Code', previous: new \RuntimeException('no')),
            InvalidOutputValueException::notAnInteger($typed),
            InvalidOutputValueException::notRepresentable(value: $typed, type: 'ID'),
        ];

        foreach ($failures as $failure) {
            self::assertStringNotContainsString($typed, $failure->getMessage());
        }

        self::assertSame($typed, $failures[0]->value);
        self::assertStringContainsString($typed, $failures[0]->clientMessage(), 'the client sees the value it sent');
        self::assertStringNotContainsString($typed, $failures[6]->clientMessage(), 'a resolved value never reaches the client');
    }

    #[Test]
    public function aVariableOrArgumentKeepsTheFailureOfItsValueAsPrevious(): void
    {
        $value = InvalidInputValueException::notParsed(value: 1.5, path: 'id', type: 'Int', previous: InvalidInputValueException::notAnInteger(1.5));
        $variable = InvalidInputValueException::variableInvalid(variable: 'id', previous: $value);
        $argument = InvalidInputValueException::argumentInvalid(argument: 'id', previous: $value);

        self::assertSame($value, $variable->getPrevious());
        self::assertSame($value, $argument->getPrevious());
        self::assertSame(1.5, $value->value);
        self::assertNull($variable->value);
    }

    /** @return iterable<string, array{class-string<GraphQLException>, class-string|null, class-string}> */
    public static function blocks(): iterable
    {
        $schema = [
            InvalidTypeSystemNameException::class, ReservedTypeSystemNameException::class, DuplicateTypeException::class, UnknownTypeException::class,
            DuplicateMemberException::class, EmptyTypeException::class, NotAnOutputTypeException::class, NotAnInputTypeException::class,
            InvalidUnionMemberException::class, InvalidInterfaceException::class, InvalidImplementationException::class, NestedNonNullException::class,
        ];

        foreach ($schema as $class) {
            yield $class => [$class, SchemaException::class, Configuration::class];
        }

        yield InvalidDocumentNameException::class => [InvalidDocumentNameException::class, InvalidOperationException::class, Protocol::class];
        yield EmptySelectionSetException::class => [EmptySelectionSetException::class, InvalidOperationException::class, Protocol::class];
        yield InvalidLocationException::class => [InvalidLocationException::class, InvalidOperationException::class, Configuration::class];
        yield InvalidInputValueException::class => [InvalidInputValueException::class, CoercionException::class, Validation::class];
        yield InvalidOutputValueException::class => [InvalidOutputValueException::class, CoercionException::class, Configuration::class];
        yield NullForNonNullFieldException::class => [NullForNonNullFieldException::class, CoercionException::class, Configuration::class];
        yield InvalidBatchResultException::class => [InvalidBatchResultException::class, null, Configuration::class];
        yield UnsupportedRequestException::class => [UnsupportedRequestException::class, null, Configuration::class];
        yield InvalidSettingException::class => [InvalidSettingException::class, null, Configuration::class];
    }

    /**
     * A catch of the interface of a block keeps working after the split, and
     * each failure belongs to the family of whoever fixes it (E-075, E-076).
     *
     * @param class-string<GraphQLException> $class
     * @param class-string|null $interface
     * @param class-string $family
     */
    #[Test]
    #[DataProvider('blocks')]
    public function eachFailureBelongsToItsBlockAndFamily(string $class, ?string $interface, string $family): void
    {
        $type = new \ReflectionClass($class);
        $interfaces = [SchemaException::class, InvalidOperationException::class, CoercionException::class];

        self::assertTrue($type->isFinal(), $class);
        self::assertTrue($type->implementsInterface($family), $class . ' is a ' . $family);
        self::assertSame($interface === CoercionException::class, $type->implementsInterface(ClientSafe::class), $class . ': ClientSafe');

        foreach ($interfaces as $candidate) {
            self::assertSame($candidate === $interface, $type->implementsInterface($candidate), $class . ' and ' . $candidate);
        }
    }

    #[Test]
    public function theCodeTableOwnsBlockGql2600To2699(): void
    {
        self::assertSame('GQL', GqlCode::prefix());
        self::assertSame(2600, GqlCode::block()->first);
        self::assertSame(2699, GqlCode::block()->last);
    }

    #[Test]
    public function quotedNamesAreEscapedAndControlCharactersNeutralised(): void
    {
        $exception = DuplicateTypeException::definedTwice("Us\ner\"");

        self::assertSame('[GQL_2603] Type "Us\\ner\\"" is defined more than once.', $exception->getMessage());
    }
}
