<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Exception\ConfigurationException;
use KaririCode\GraphQL\Exception\ExecutionException;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\GraphQLException;
use KaririCode\GraphQL\Exception\InvalidOperationException;
use KaririCode\GraphQL\Exception\SchemaException;
use KaririCode\GraphQL\Exception\UnsupportedRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): GraphQLException, GqlCode, class-string, string}> */
    public static function constructors(): iterable
    {
        yield 'invalid name' => [static fn(): GraphQLException => SchemaException::invalidName('type', '1st'), GqlCode::InvalidTypeSystemName, Configuration::class, '[GQL_2601] Type name "1st" is not a GraphQL name: a letter or "_" followed by letters, digits or "_".'];
        yield 'reserved name' => [static fn(): GraphQLException => SchemaException::reservedName('field', '__x'), GqlCode::ReservedTypeSystemName, Configuration::class, '[GQL_2602] Field name "__x" is reserved: names starting with "__" belong to introspection, and enum values cannot be true, false or null.'];
        yield 'duplicate type' => [static fn(): GraphQLException => SchemaException::duplicateType('User'), GqlCode::DuplicateType, Configuration::class, '[GQL_2603] Type "User" is defined more than once.'];
        yield 'unknown type' => [static fn(): GraphQLException => SchemaException::unknownType('Usr', 'field Query.user'), GqlCode::UnknownType, Configuration::class, '[GQL_2604] Type "Usr" referenced by field Query.user is not defined in the schema.'];
        yield 'duplicate member' => [static fn(): GraphQLException => SchemaException::duplicateMember('argument', 'field Query.user', 'id'), GqlCode::DuplicateMember, Configuration::class, '[GQL_2605] Argument "id" is defined more than once in field Query.user.'];
        yield 'empty type' => [static fn(): GraphQLException => SchemaException::emptyType('type', 'User'), GqlCode::EmptyType, Configuration::class, '[GQL_2606] Type "User" must define at least one field.'];
        yield 'empty enum' => [static fn(): GraphQLException => SchemaException::emptyType('enum', 'Role'), GqlCode::EmptyType, Configuration::class, '[GQL_2606] Enum "Role" must define at least one value.'];
        yield 'empty union' => [static fn(): GraphQLException => SchemaException::emptyType('union', 'Result'), GqlCode::EmptyType, Configuration::class, '[GQL_2606] Union "Result" must define at least one member type.'];
        yield 'not output' => [static fn(): GraphQLException => SchemaException::notAnOutputType('field Query.user', 'UserInput'), GqlCode::NotAnOutputType, Configuration::class, '[GQL_2607] The type of field Query.user must be an output type; "UserInput" is an input object.'];
        yield 'not input' => [static fn(): GraphQLException => SchemaException::notAnInputType('argument Query.user(filter:)', 'User'), GqlCode::NotAnInputType, Configuration::class, '[GQL_2608] The type of argument Query.user(filter:) must be an input type; "User" is an object, interface or union.'];
        yield 'union member' => [static fn(): GraphQLException => SchemaException::invalidUnionMember('Result', 'Node'), GqlCode::InvalidUnionMember, Configuration::class, '[GQL_2609] Union "Result" can only include object types; "Node" is not one.'];
        yield 'interface' => [static fn(): GraphQLException => SchemaException::invalidInterface('User', 'Post'), GqlCode::InvalidInterface, Configuration::class, '[GQL_2610] Type "User" can only implement interfaces; "Post" is not one.'];
        yield 'implementation' => [static fn(): GraphQLException => SchemaException::invalidImplementation('User', 'Node', 'field id is missing'), GqlCode::InvalidImplementation, Configuration::class, '[GQL_2611] Type "User" does not implement interface "Node": field id is missing.'];
        yield 'nested non-null' => [static fn(): GraphQLException => SchemaException::nestedNonNull(), GqlCode::NestedNonNull, Configuration::class, '[GQL_2612] A non-null type cannot wrap another non-null type.'];
        yield 'operation name' => [static fn(): GraphQLException => InvalidOperationException::invalidName('field', '1st'), GqlCode::InvalidDocumentName, Validation::class, '[GQL_2630] Field name "1st" is not a GraphQL name: a letter or "_" followed by letters, digits or "_".'];
        yield 'empty selection' => [static fn(): GraphQLException => InvalidOperationException::emptySelectionSet('field user'), GqlCode::EmptySelectionSet, Validation::class, '[GQL_2631] The selection set of field user is empty; GraphQL requires at least one selection.'];
        yield 'batch result' => [static fn(): GraphQLException => ExecutionException::invalidBatchResult('string'), GqlCode::InvalidBatchResult, Runtime::class, '[GQL_2650] A DataLoader batch function returned string; it must return an array keyed by the requested keys.'];
        yield 'request' => [static fn(): GraphQLException => UnsupportedRequestException::notAGraphQLRequest(), GqlCode::UnsupportedRequest, Validation::class, '[GQL_2680] The request is not a PSR-7 server request carrying a parsed operation, or it sends a mutation without POST.'];
        yield 'setting' => [static fn(): GraphQLException => ConfigurationException::invalidSetting('ExecutionLimits', 'maxDepth must be at least 1'), GqlCode::InvalidSetting, Configuration::class, '[GQL_2690] Invalid ExecutionLimits setting: maxDepth must be at least 1.'];
    }

    /**
     * @param \Closure(): GraphQLException $build
     * @param class-string $family
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyAndMessage(\Closure $build, GqlCode $code, string $family, string $message): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());
    }

    #[Test]
    public function invalidLocationNamesBothNumbers(): void
    {
        $exception = InvalidOperationException::invalidLocation(0, 7);

        self::assertSame(GqlCode::InvalidLocation, $exception->errorCode);
        self::assertSame('[GQL_2632] Source location 0:7 is invalid; lines and columns start at 1.', $exception->getMessage());
    }

    #[Test]
    public function coercionFailuresAreClientSafeWithoutTheCodePrefix(): void
    {
        $input = CoercionException::invalidInput('Int cannot represent non-integer value: "x"');
        $output = CoercionException::invalidOutput('String cannot represent a value of type array.');
        $null = CoercionException::nullForNonNull('User.name');

        self::assertSame(GqlCode::InvalidInputValue, $input->errorCode);
        self::assertSame('[GQL_2640] Int cannot represent non-integer value: "x"', $input->getMessage());
        self::assertSame('Int cannot represent non-integer value: "x"', $input->clientMessage());
        self::assertSame(['code' => 'BAD_USER_INPUT'], $input->extensions());
        self::assertSame(GqlCode::InvalidOutputValue, $output->errorCode);
        self::assertSame(['code' => 'INTERNAL_SERVER_ERROR'], $output->extensions());
        self::assertSame(GqlCode::NullForNonNullField, $null->errorCode);
        self::assertSame('Cannot return null for non-nullable field User.name.', $null->clientMessage());
        self::assertSame(['code' => 'INTERNAL_SERVER_ERROR'], $null->extensions());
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
        $exception = SchemaException::duplicateType("Us\ner\"");

        self::assertSame('[GQL_2603] Type "Us\\ner\\"" is defined more than once.', $exception->getMessage());
    }
}
