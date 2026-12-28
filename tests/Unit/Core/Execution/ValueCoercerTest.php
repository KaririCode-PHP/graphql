<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Execution;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Definition\Undefined;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Exception\CoercionException;
use KaririCode\GraphQL\Exception\InvalidInputValueException;
use KaririCode\GraphQL\Core\Execution\ValueCoercer;
use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\EnumType;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\ScalarType;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValueCoercerTest extends TestCase
{
    private ValueCoercer $coercer;

    protected function setUp(): void
    {
        $point = new InputObjectType('Point', [new Argument('x', new NonNullType('Int')), new Argument('y', 'Int', defaultValue: 0), new Argument('label', 'String')]);
        $shape = new InputObjectType('Shape', [new Argument('points', new ListType(new NonNullType('Point'))), new Argument('color', 'Color', defaultValue: 'red')]);
        $color = new EnumType('Color', ['RED' => 'red', 'BLUE' => 'blue']);
        $secret = new ScalarType('Secret', static fn(mixed $value): mixed => $value, static fn(mixed $value): never => throw new LogicException('regex /^s-[0-9]+$/ failed at offset 3'));
        $schema = new Schema(new ObjectType('Query', [new FieldDefinition('draw', 'Int', [new Argument('shape', $shape), new Argument('secret', $secret)])]), types: [$point, $color]);
        $this->coercer = new ValueCoercer($schema);
    }

    /** @return iterable<string, array{VariableDefinition, array<string, mixed>, array<string, mixed>}> */
    public static function coercedVariables(): iterable
    {
        yield 'provided' => [new VariableDefinition('n', 'Int'), ['n' => 3], ['n' => 3]];
        yield 'provided null' => [new VariableDefinition('n', 'Int'), ['n' => null], ['n' => null]];
        yield 'absent' => [new VariableDefinition('n', 'Int'), [], []];
        yield 'absent with default' => [new VariableDefinition('n', 'Int', defaultValue: 5), [], ['n' => 5]];
        yield 'absent with null default' => [new VariableDefinition('n', 'Int', defaultValue: null), [], ['n' => null]];
        yield 'enum default literal' => [new VariableDefinition('c', 'Color', defaultValue: new EnumLiteral('BLUE')), [], ['c' => 'blue']];
        yield 'single value as list' => [new VariableDefinition('ns', new ListType('Int')), ['ns' => 4], ['ns' => [4]]];
        yield 'list' => [new VariableDefinition('ns', new ListType('Int')), ['ns' => [1, 2]], ['ns' => [1, 2]]];
        yield 'empty list' => [new VariableDefinition('ns', new ListType('Int')), ['ns' => []], ['ns' => []]];
        yield 'enum by name' => [new VariableDefinition('c', 'Color'), ['c' => 'RED'], ['c' => 'red']];
        yield 'input object with defaults' => [new VariableDefinition('p', 'Point'), ['p' => ['x' => 1]], ['p' => ['x' => 1, 'y' => 0]]];
        yield 'input object with null' => [new VariableDefinition('p', 'Point'), ['p' => ['x' => 1, 'label' => null]], ['p' => ['x' => 1, 'y' => 0, 'label' => null]]];
        yield 'nested lists of objects' => [new VariableDefinition('s', 'Shape'), ['s' => ['points' => [['x' => 1], ['x' => 2, 'y' => 3]]]], ['s' => ['points' => [['x' => 1, 'y' => 0], ['x' => 2, 'y' => 3]], 'color' => 'red']]];
        yield 'one object for a list' => [new VariableDefinition('s', 'Shape'), ['s' => ['points' => ['x' => 1]]], ['s' => ['points' => [['x' => 1, 'y' => 0]], 'color' => 'red']]];
    }

    /**
     * @param array<string, mixed> $inputs
     * @param array<string, mixed> $expected
     */
    #[Test]
    #[DataProvider('coercedVariables')]
    public function variablesAreCoercedToTheirTypes(VariableDefinition $definition, array $inputs, array $expected): void
    {
        $coerced = $this->coercer->variables([$definition], $inputs);

        self::assertSame([], $coerced->errors);
        self::assertSame($expected, $coerced->values);
    }

    /** @return iterable<string, array{VariableDefinition, array<string, mixed>, string}> */
    public static function rejectedVariables(): iterable
    {
        yield 'required and absent' => [new VariableDefinition('n', new NonNullType('Int')), [], 'Variable "$n" of required type "Int!" was not provided.'];
        yield 'required and null' => [new VariableDefinition('n', new NonNullType('Int')), ['n' => null], 'Variable "$n" got invalid value null; Expected non-nullable type "Int!" not to be null.'];
        yield 'wrong scalar' => [new VariableDefinition('n', 'Int'), ['n' => 'x'], 'Variable "$n" got invalid value "x"; Int cannot represent non-integer value: "x"'];
        yield 'list item' => [new VariableDefinition('ns', new ListType(new NonNullType('Int'))), ['ns' => [1, null]], 'Variable "$ns" got invalid value null at "ns[1]"; Expected non-nullable type "Int!" not to be null.'];
        yield 'unknown enum' => [new VariableDefinition('c', 'Color'), ['c' => 'GREEN'], 'Variable "$c" got invalid value "GREEN"; Value "GREEN" does not exist in "Color" enum.'];
        yield 'enum by value' => [new VariableDefinition('c', 'Color'), ['c' => 'red'], 'Variable "$c" got invalid value "red"; Value "red" does not exist in "Color" enum.'];
        yield 'scalar for an object' => [new VariableDefinition('p', 'Point'), ['p' => 3], 'Variable "$p" got invalid value 3; Expected type "Point" to be an object.'];
        yield 'list for an object' => [new VariableDefinition('p', 'Point'), ['p' => [1, 2]], 'Variable "$p" got invalid value [1, 2]; Expected type "Point" to be an object.'];
        yield 'unknown field' => [new VariableDefinition('p', 'Point'), ['p' => ['x' => 1, 'z' => 2]], 'Variable "$p" got invalid value {x: 1, z: 2}; Field "z" is not defined by type "Point".'];
        yield 'missing required field' => [new VariableDefinition('p', 'Point'), ['p' => ['y' => 1]], 'Variable "$p" got invalid value {y: 1}; Field "x" of required type "Int!" was not provided.'];
        yield 'nested field' => [new VariableDefinition('s', 'Shape'), ['s' => ['points' => [['x' => 'one']]]], 'Variable "$s" got invalid value "one" at "s.points[0].x"; Int cannot represent non-integer value: "one"'];
        yield 'custom scalar failure is masked' => [new VariableDefinition('s', 'Secret'), ['s' => 'abc'], 'Variable "$s" got invalid value "abc"; Expected type "Secret".'];
    }

    /** @param array<string, mixed> $inputs */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('rejectedVariables')]
    public function variablesThatDoNotCoerceAreReportedOneByOne(VariableDefinition $definition, array $inputs, string $message): void
    {
        $coerced = $this->coercer->variables([$definition, new VariableDefinition('ok', 'Int')], [...$inputs, 'ok' => 1]);

        self::assertSame(['ok' => 1], $coerced->values);
        self::assertEquals([GraphQLError::badInput($message)], $coerced->errors);
    }

    #[Test]
    public function argumentsTakeLiteralsVariablesAndDefaults(): void
    {
        $definitions = [new Argument('a', 'Int'), new Argument('b', 'Int', defaultValue: 7), new Argument('c', 'Int'), new Argument('d', 'Int', defaultValue: 1), new Argument('e', 'Int')];

        self::assertSame(
            ['a' => 1, 'b' => 7, 'c' => 3, 'd' => 1],
            $this->coercer->arguments($definitions, ['a' => 1, 'c' => new Variable('three'), 'd' => new Variable('absent'), 'e' => new Variable('absent')], ['three' => 3]),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequiredArgumentMustBePresentAndNotNull(): void
    {
        $definitions = [new Argument('id', new NonNullType('ID'))];

        foreach ([
            [[], [], 'Argument "id" of required type "ID!" was not provided.'],
            [['id' => new Variable('v')], [], 'Argument "id" of required type "ID!" was not provided.'],
            [['id' => new Variable('v')], ['v' => null], 'Argument "id" of non-null type "ID!" must not be null.'],
            [['id' => true], [], 'Argument "id" has invalid value true; ID cannot represent value: true'],
        ] as [$nodes, $variables, $message]) {
            try {
                $this->coercer->arguments($definitions, $nodes, $variables);
                self::fail('expected a CoercionException');
            } catch (CoercionException $error) {
                self::assertSame($message, $error->clientMessage());
            }
        }
    }

    #[Test]
    public function literalsReplaceVariablesAtAnyDepth(): void
    {
        $variables = ['x' => 4, 'none' => null];

        self::assertSame(['points' => [['x' => 4, 'y' => 0]], 'color' => 'blue'], $this->coercer->literal(['points' => [['x' => new Variable('x')]], 'color' => new EnumLiteral('BLUE')], 'Shape', $variables));
        self::assertSame([4, null], $this->coercer->literal([new Variable('x'), new Variable('missing')], new ListType('Int'), $variables));
        self::assertSame([4], $this->coercer->literal(new Variable('x'), new ListType('Int'), ['x' => [4]]));
        self::assertSame([5], $this->coercer->literal(5, new ListType('Int'), []));
        self::assertSame(Undefined::Value, $this->coercer->literal(new Variable('missing'), 'Int', $variables));
        self::assertSame(['x' => 1, 'y' => 0], $this->coercer->literal(['x' => 1, 'y' => new Variable('missing')], 'Point', $variables));
        self::assertNull($this->coercer->literal(null, 'Int', []));
    }

    /** @return iterable<string, array{mixed, string, string}> */
    public static function rejectedLiterals(): iterable
    {
        yield 'null for non-null' => [null, 'Point!', 'null; Expected non-nullable type "Point!" not to be null.'];
        yield 'string for an enum' => ['BLUE', 'Color', '"BLUE"; Enum "Color" cannot represent non-enum value.'];
        yield 'unknown enum literal' => [new EnumLiteral('GREEN'), 'Color', 'GREEN; Value "GREEN" does not exist in "Color" enum.'];
        yield 'enum literal for a scalar' => [new EnumLiteral('ONE'), 'Int', 'ONE; Expected type "Int".'];
        yield 'scalar for an object' => [1, 'Point', '1; Expected type "Point" to be an object.'];
        yield 'list for an object' => [[1], 'Point', '[1]; Expected type "Point" to be an object.'];
        yield 'missing required field' => [['y' => 1], 'Point', '{y: 1}; Field "x" of required type "Int!" was not provided.'];
        yield 'null required field' => [['x' => null], 'Point', 'null; Expected non-nullable type "Int!" not to be null.'];
        yield 'required field from a null variable' => [['x' => new Variable('none')], 'Point', '{x: $none}; Field "x" of non-null type "Int!" must not be null.'];
        yield 'required field from an absent variable' => [['x' => new Variable('absent')], 'Point', '{x: $absent}; Field "x" of required type "Int!" was not provided.'];
        yield 'custom scalar failure is masked' => ['abc', 'Secret', '"abc"; Expected type "Secret".'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('rejectedLiterals')]
    public function literalsThatDoNotCoerceAreRejected(mixed $literal, string $type, string $message): void
    {
        $resolved = $type === 'Point!' ? new NonNullType('Point') : $type;
        $types = ['Secret' => static fn(): ScalarType => new ScalarType('Secret', static fn(mixed $value): mixed => $value, static fn(): never => throw new LogicException('detail'))];

        try {
            if ($type === 'Secret') {
                $schema = new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', [new Argument('s', $types['Secret']())])]));
                (new ValueCoercer($schema))->literal($literal, 'Secret', []);
            } else {
                $this->coercer->literal($literal, $resolved, ['none' => null]);
            }

            self::fail('expected a CoercionException');
        } catch (CoercionException $error) {
            self::assertSame($message, $error->clientMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anOutputTypeIsNotAnInputType(): void
    {
        $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
        $coercer = new ValueCoercer(new Schema(new ObjectType('Query', [new FieldDefinition('me', $user)])));

        try {
            $coercer->literal(1, 'User', []);
            self::fail('expected a CoercionException');
        } catch (CoercionException $error) {
            self::assertSame('1; Expected an input type, found User.', $error->clientMessage());
        }

        self::assertEquals(
            [GraphQLError::badInput('Variable "$u" got invalid value 1; Expected an input type, found User.')],
            $coercer->variables([new VariableDefinition('u', new ListType('User'))], ['u' => 1])->errors,
        );
        self::assertEquals(
            [GraphQLError::badInput('Variable "$u" got invalid value 1 at "u[0]"; Expected an input type, found User.')],
            $coercer->variables([new VariableDefinition('u', new ListType('User'))], ['u' => [1, 2]])->errors,
        );
    }

    #[Test]
    public function aClientSafeParseErrorKeepsItsMessage(): void
    {
        $zip = new ScalarType('Zip', static fn(mixed $value): mixed => $value, static fn(mixed $value): string => is_string($value) && strlen($value) === 5 ? $value : throw InvalidInputValueException::notRepresentable(value: $value, type: 'Zip'));
        $coercer = new ValueCoercer(new Schema(new ObjectType('Query', [new FieldDefinition('a', 'Int', [new Argument('zip', $zip)])])));

        self::assertSame('12345', $coercer->literal('12345', 'Zip', []));
        self::assertEquals([GraphQLError::badInput('Variable "$z" got invalid value "1"; Zip cannot represent value: "1"')], $coercer->variables([new VariableDefinition('z', 'Zip')], ['z' => '1'])->errors);

        try {
            $coercer->literal('1', 'Zip', []);
            self::fail('expected an InvalidInputValueException');
        } catch (InvalidInputValueException $error) {
            self::assertSame('"1"; Zip cannot represent value: "1"', $error->clientMessage());
            self::assertSame('[GQL_2640] Leaf type "Zip" refused the value.', $error->getMessage());
            self::assertInstanceOf(InvalidInputValueException::class, $error->getPrevious());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function theErrorsOfVariablesQuoteNoLongNameAndStopAfterTheFirstHundred(): void
    {
        $name = str_repeat('n', 64);
        $key = str_repeat('é ', 32);

        self::assertEquals(
            [GraphQLError::badInput("Variable \"\${$name}…\" got invalid value {{$key}…: 1}; Field \"{$key}…\" is not defined by type \"Point\".")],
            $this->coercer->variables([new VariableDefinition($name . 'n', 'Point')], [$name . 'n' => [$key . 'é' => 1]])->errors,
        );

        $required = static fn(int $count): array => array_map(static fn(int $index): VariableDefinition => new VariableDefinition('v' . $index, new NonNullType('Int')), range(1, $count));

        self::assertCount(100, $this->coercer->variables($required(100), [])->errors);

        $errors = $this->coercer->variables($required(300), [])->errors;

        self::assertCount(101, $errors);
        self::assertEquals(GraphQLError::badInput('There are more errors; only the first 100 are listed.'), $errors[100]);
    }
}
