<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Error;

use KaririCode\GraphQL\Core\Error\ErrorList;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Error\ValuePrinter;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Language\Variable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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

    #[Test]
    public function aLongTextIsCutBetweenCharactersOfAnyWidth(): void
    {
        foreach (['a', 'é', '€', '😀'] as $character) {
            $kept = str_repeat($character, 64);

            self::assertSame("\"{$kept}\"", ValuePrinter::print($kept));
            self::assertSame("\"a{$character}\"", ValuePrinter::print('a' . $character));

            foreach ([65, 66, 5_000] as $length) {
                $text = str_repeat($character, $length);

                self::assertSame("\"{$kept}\"…", ValuePrinter::print($text));
                self::assertSame("{{$kept}…: 1}", ValuePrinter::print([$text => 1]));
            }
        }

        self::assertSame('"' . str_repeat('?', 64) . '"…', ValuePrinter::print(str_repeat("\xFF", 5_000)));
    }

    #[Test]
    public function theCostOfPrintingALongTextDoesNotGrowWithItsLength(): void
    {
        $short = str_repeat('é', 500);
        $long = str_repeat('é', 1_000_000);

        self::assertLessThan(20 * self::nanosecondsToPrint($short), self::nanosecondsToPrint($long));
        self::assertLessThan(20 * self::nanosecondsToPrint([$short => 1]), self::nanosecondsToPrint([$long => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLongNameInsideAValueIsCutAtSixtyFourCharacters(): void
    {
        $name = str_repeat('n', 64);

        self::assertSame($name, ValuePrinter::print(new EnumLiteral($name)));
        self::assertSame($name . '…', ValuePrinter::print(new EnumLiteral($name . 'n')));
        self::assertSame('$' . $name . '…', ValuePrinter::print(new Variable($name . 'n')));
        self::assertSame('{' . $name . '…: 1}', ValuePrinter::print([$name . 'n' => 1]));
        self::assertSame('{' . str_repeat('é', 64) . '…: 1}', ValuePrinter::print([str_repeat('é', 65) => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWideValueIsCutAfterTwoHundredAndFiftySixBytes(): void
    {
        self::assertSame('[' . implode(', ', array_fill(0, 86, 1)) . ']', ValuePrinter::print(array_fill(0, 86, 1)));
        self::assertSame('[' . implode(', ', array_fill(0, 87, 1)) . ', …]', ValuePrinter::print(array_fill(0, 88, 1)));
        self::assertLessThan(2_048, strlen(ValuePrinter::print(array_fill(0, 500, array_fill(0, 500, array_fill(0, 500, 'a'))))));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMessageAboutTheRequestCutsLongNamesAndItsOwnLength(): void
    {
        $name = str_repeat('n', 64);

        foreach ([GraphQLError::validation(...), GraphQLError::badInput(...)] as $error) {
            self::assertSame("Unknown argument \"{$name}\" on field \"Query.a\".", $error("Unknown argument \"{$name}\" on field \"Query.a\".")->message);
            self::assertSame("Unknown argument \"{$name}…\" on field \"{$name}…\".", $error("Unknown argument \"{$name}n\" on field \"{$name}nnn\".")->message);
            self::assertSame(str_repeat('é ', 512), $error(str_repeat('é ', 512))->message);
            self::assertSame(str_repeat('é ', 512) . '…', $error(str_repeat('é ', 513))->message);
        }
    }

    #[Test]
    public function theEntryForTheErrorsLeftOutCarriesOnlyTheCodeOfTheFirst(): void
    {
        $errors = new ErrorList();

        for ($index = 0; $index < 105; ++$index) {
            self::assertSame($index > 100, $errors->isClosed());
            $errors->add(new GraphQLError('Boom.', extensions: $index < 100 ? [] : ['code' => 'C' . $index, 'reason' => 7]));
        }

        self::assertCount(101, $errors->all());
        self::assertSame(['code' => 'C100'], $errors->all()[100]->extensions);
    }

    /** The fastest of several runs, so that a busy machine does not decide the result. */
    private static function nanosecondsToPrint(mixed $value): int
    {
        $fastest = PHP_INT_MAX;

        for ($run = 0; $run < 20; ++$run) {
            $start = hrtime(true);
            ValuePrinter::print($value);
            $fastest = min($fastest, hrtime(true) - $start);
        }

        return $fastest;
    }
}
