<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Type;

use KaririCode\GraphQL\Enum\ScalarTypeName;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Core\Type\Scalars;
use KaririCode\GraphQL\Core\Type\ScalarType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;

final class ScalarsTest extends TestCase
{
    /** @return iterable<string, array{string, mixed, mixed}> */
    public static function serialized(): iterable
    {
        yield 'Int from int' => ['Int', 42, 42];
        yield 'Int from true' => ['Int', true, 1];
        yield 'Int from false' => ['Int', false, 0];
        yield 'Int from integral float' => ['Int', 7.0, 7];
        yield 'Int from negative integral float' => ['Int', -3.0, -3];
        yield 'Int from integer string' => ['Int', '123', 123];
        yield 'Int from negative string' => ['Int', '-5', -5];
        yield 'Int from zero string' => ['Int', '0', 0];
        yield 'Int at the minimum' => ['Int', -2147483648, -2147483648];
        yield 'Int at the maximum' => ['Int', 2147483647, 2147483647];
        yield 'Float from float' => ['Float', 1.5, 1.5];
        yield 'Float from int' => ['Float', 2, 2.0];
        yield 'Float from true' => ['Float', true, 1.0];
        yield 'Float from false' => ['Float', false, 0.0];
        yield 'Float from numeric string' => ['Float', '2.5', 2.5];
        yield 'String from string' => ['String', 'text', 'text'];
        yield 'String from int' => ['String', 10, '10'];
        yield 'String from float' => ['String', 1.25, '1.25'];
        yield 'String from true' => ['String', true, 'true'];
        yield 'String from false' => ['String', false, 'false'];
        yield 'Boolean from bool' => ['Boolean', false, false];
        yield 'Boolean from non-zero int' => ['Boolean', 3, true];
        yield 'Boolean from zero' => ['Boolean', 0, false];
        yield 'Boolean from non-zero float' => ['Boolean', 0.5, true];
        yield 'Boolean from zero float' => ['Boolean', 0.0, false];
        yield 'ID from string' => ['ID', 'abc', 'abc'];
        yield 'ID from int' => ['ID', 42, '42'];
    }

    #[Test]
    #[DataProvider('serialized')]
    public function serializeConvertsWithoutLoss(string $scalar, mixed $value, mixed $expected): void
    {
        self::assertSame($expected, self::scalar($scalar)->serialize($value));
    }

    #[Test]
    public function stringsAndIdsSerializeStringables(): void
    {
        $value = new class implements Stringable {
            public function __toString(): string
            {
                return 'U-1';
            }
        };

        self::assertSame('U-1', Scalars::string()->serialize($value));
        self::assertSame('U-1', Scalars::id()->serialize($value));
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function unserializable(): iterable
    {
        yield 'Int from fraction' => ['Int', 1.5, 'Int cannot represent a non-integer value of type float.'];
        yield 'Int from text' => ['Int', 'abc', 'Int cannot represent a non-integer value of type string.'];
        yield 'Int from fractional string' => ['Int', '1.5', 'Int cannot represent a non-integer value of type string.'];
        yield 'Int from leading zero' => ['Int', '01', 'Int cannot represent a non-integer value of type string.'];
        yield 'Int from array' => ['Int', [1], 'Int cannot represent a non-integer value of type array.'];
        yield 'Int from INF' => ['Int', INF, 'Int cannot represent a non-integer value of type float.'];
        yield 'Int from NAN' => ['Int', NAN, 'Int cannot represent a non-integer value of type float.'];
        yield 'Int over 32 bits' => ['Int', 2147483648, 'Int cannot represent a value outside the signed 32-bit range.'];
        yield 'Int under 32 bits' => ['Int', -2147483649, 'Int cannot represent a value outside the signed 32-bit range.'];
        yield 'Int float over 32 bits' => ['Int', 1e10, 'Int cannot represent a value outside the signed 32-bit range.'];
        yield 'Int string over 32 bits' => ['Int', '99999999999', 'Int cannot represent a value outside the signed 32-bit range.'];
        yield 'Float from text' => ['Float', 'abc', 'Float cannot represent a non-numeric value of type string.'];
        yield 'Float from INF' => ['Float', INF, 'Float cannot represent a non-numeric value of type float.'];
        yield 'Float from null-like object' => ['Float', new stdClass(), 'Float cannot represent a non-numeric value of type stdClass.'];
        yield 'String from array' => ['String', ['a'], 'String cannot represent a value of type array.'];
        yield 'String from INF' => ['String', INF, 'String cannot represent a value of type float.'];
        yield 'String from object' => ['String', new stdClass(), 'String cannot represent a value of type stdClass.'];
        yield 'Boolean from string' => ['Boolean', 'true', 'Boolean cannot represent a non-boolean value of type string.'];
        yield 'Boolean from NAN' => ['Boolean', NAN, 'Boolean cannot represent a non-boolean value of type float.'];
        yield 'ID from float' => ['ID', 1.0, 'ID cannot represent a value of type float.'];
        yield 'ID from bool' => ['ID', true, 'ID cannot represent a value of type bool.'];
    }

    /** An output error names the type of the value, never the value itself. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('unserializable')]
    public function serializeRejectsWhatWouldLoseInformation(string $scalar, mixed $value, string $message): void
    {
        try {
            self::scalar($scalar)->serialize($value);
            self::fail('expected a CoercionException');
        } catch (CoercionException $error) {
            self::assertSame(GqlCode::InvalidOutputValue, $error->errorCode);
            self::assertSame($message, $error->clientMessage());
        }
    }

    /** @return iterable<string, array{string, mixed, mixed}> */
    public static function parsed(): iterable
    {
        yield 'Int from int' => ['Int', 5, 5];
        yield 'Int from integral float' => ['Int', 5.0, 5];
        yield 'Int at the minimum' => ['Int', -2147483648, -2147483648];
        yield 'Int at the maximum' => ['Int', 2147483647, 2147483647];
        yield 'Float from float' => ['Float', 0.25, 0.25];
        yield 'Float from int' => ['Float', 3, 3.0];
        yield 'String from string' => ['String', 'x', 'x'];
        yield 'Boolean from bool' => ['Boolean', true, true];
        yield 'ID from string' => ['ID', 'id-1', 'id-1'];
        yield 'ID from int' => ['ID', 9, '9'];
    }

    #[Test]
    #[DataProvider('parsed')]
    public function parseAcceptsOnlyItsOwnKind(string $scalar, mixed $value, mixed $expected): void
    {
        self::assertSame($expected, self::scalar($scalar)->parseValue($value));
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function unparsable(): iterable
    {
        yield 'Int from string' => ['Int', '7', 'Int cannot represent non-integer value: "7"'];
        yield 'Int from fraction' => ['Int', 7.5, 'Int cannot represent non-integer value: 7.5'];
        yield 'Int from bool' => ['Int', true, 'Int cannot represent non-integer value: true'];
        yield 'Int over 32 bits' => ['Int', 2147483648, 'Int cannot represent non 32-bit signed integer value: 2147483648'];
        yield 'Int under 32 bits' => ['Int', -2147483649, 'Int cannot represent non 32-bit signed integer value: -2147483649'];
        yield 'Float from string' => ['Float', '1.5', 'Float cannot represent non numeric value: "1.5"'];
        yield 'Float from NAN' => ['Float', NAN, 'Float cannot represent non numeric value: NaN'];
        yield 'String from int' => ['String', 1, 'String cannot represent a non string value: 1'];
        yield 'Boolean from int' => ['Boolean', 1, 'Boolean cannot represent a non boolean value: 1'];
        yield 'ID from float' => ['ID', 1.0, 'ID cannot represent value: 1.0'];
        yield 'ID from list' => ['ID', [1], 'ID cannot represent value: [1]'];
    }

    /** An input error quotes the input: the client sent it. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('unparsable')]
    public function parseRejectsOtherKinds(string $scalar, mixed $value, string $message): void
    {
        try {
            self::scalar($scalar)->parseValue($value);
            self::fail('expected a CoercionException');
        } catch (CoercionException $error) {
            self::assertSame(GqlCode::InvalidInputValue, $error->errorCode);
            self::assertSame($message, $error->clientMessage());
        }
    }

    #[Test]
    public function theBuiltInsCarryTheirNamesAndDescriptions(): void
    {
        $descriptions = [];

        foreach (ScalarTypeName::cases() as $case) {
            $type = $case->type();
            self::assertSame($case->name, $type->name);
            $descriptions[$type->name] = $type->description;
        }

        self::assertSame([
            'Int' => 'A signed 32-bit integer.',
            'Float' => 'A signed double-precision floating-point value.',
            'String' => 'UTF-8 text.',
            'Boolean' => 'true or false.',
            'ID' => 'A unique identifier, serialized as a string.',
        ], $descriptions);
    }

    #[Test]
    public function aCustomScalarDelegatesToItsClosures(): void
    {
        $upper = new ScalarType(
            name: 'Upper',
            serializer: static fn(mixed $value): string => strtoupper((string) (is_scalar($value) ? $value : '')),
            parser: static fn(mixed $value): string => strtolower((string) (is_scalar($value) ? $value : '')),
            description: 'Shouts.',
        );

        self::assertSame('ABC', $upper->serialize('abc'));
        self::assertSame('abc', $upper->parseValue('ABC'));
        self::assertSame('Shouts.', $upper->description);
    }

    private static function scalar(string $name): ScalarType
    {
        $case = ScalarTypeName::tryFromName($name);
        self::assertNotNull($case);

        return $case->type();
    }
}
