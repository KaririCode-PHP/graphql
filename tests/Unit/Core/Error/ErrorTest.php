<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Error;

use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Error\ValuePrinter;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Variable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ErrorTest extends TestCase
{
    #[Test]
    public function aResponseErrorCarriesOnlyTheEntriesItHas(): void
    {
        self::assertSame(['message' => 'Boom.'], (new GraphQLError('Boom.'))->toResponse());
        self::assertSame(
            ['message' => 'Boom.', 'locations' => [['line' => 3, 'column' => 7]], 'path' => ['user', 0, 'name'], 'extensions' => ['code' => 'X']],
            (new GraphQLError('Boom.', [new Location(3, 7)], ['user', 0, 'name'], ['code' => 'X']))->toResponse(),
        );
    }

    #[Test]
    public function validationAndInputErrorsCarryTheirCodes(): void
    {
        self::assertSame(['message' => 'Bad.', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']], GraphQLError::validation('Bad.')->toResponse());
        self::assertSame(
            ['message' => 'Bad.', 'locations' => [['line' => 1, 'column' => 2]], 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']],
            GraphQLError::validation('Bad.', new Location(1, 2))->toResponse(),
        );
        self::assertSame(['message' => 'Bad.', 'extensions' => ['code' => 'BAD_USER_INPUT']], GraphQLError::badInput('Bad.')->toResponse());
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function printed(): iterable
    {
        yield 'null' => [null, 'null'];
        yield 'true' => [true, 'true'];
        yield 'false' => [false, 'false'];
        yield 'int' => [-7, '-7'];
        yield 'float' => [1.5, '1.5'];
        yield 'integral float' => [2.0, '2.0'];
        yield 'NaN' => [NAN, 'NaN'];
        yield 'infinity' => [INF, 'Infinity'];
        yield 'negative infinity' => [-INF, '-Infinity'];
        yield 'string' => ['a "b"/c', '"a \"b\"/c"'];
        yield 'newline' => ["a\nb", '"a\nb"'];
        yield 'unicode' => ['ação', '"ação"'];
        yield 'invalid utf-8' => ["a\xFFb", "\"a\u{FFFD}b\""];
        yield 'list' => [[1, 'a', null], '[1, "a", null]'];
        yield 'map' => [['id' => 1, 'tags' => ['x']], '{id: 1, tags: ["x"]}'];
        yield 'empty list' => [[], '[]'];
        yield 'enum literal' => [new EnumLiteral('ACTIVE'), 'ACTIVE'];
        yield 'variable' => [new Variable('id'), '$id'];
        yield 'object' => [new stdClass(), 'stdClass'];
        yield 'nested three levels' => [[[[1]]], '[[[1]]]'];
        yield 'nested four levels' => [[[[[1]]]], '[[[[…]]]]'];
    }

    #[Test]
    #[DataProvider('printed')]
    public function valuesPrintAsGraphQLLiterals(mixed $value, string $expected): void
    {
        self::assertSame($expected, ValuePrinter::print($value));
    }

    #[Test]
    public function longStringsAreCutAtSixtyFourCharacters(): void
    {
        self::assertSame('"' . str_repeat('a', 64) . '"', ValuePrinter::print(str_repeat('a', 64)));
        self::assertSame('"' . str_repeat('é', 64) . '"', ValuePrinter::print(str_repeat('é', 64)));
        self::assertSame('"a' . str_repeat('b', 63) . '"…', ValuePrinter::print('a' . str_repeat('b', 70)));
        self::assertSame('"' . str_repeat('é', 64) . '"…', ValuePrinter::print(str_repeat('é', 65)));
    }
}
