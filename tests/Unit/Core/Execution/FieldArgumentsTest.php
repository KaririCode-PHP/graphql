<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Execution;

use ArrayObject;
use Closure;
use DateTime;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\InputObjectType;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Core\Type\ScalarType;
use KaririCode\GraphQL\Core\Type\UnionType;
use KaririCode\GraphQL\Enum\OperationType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Validation parses each literal once, before the execution does: a scalar
 * whose value is reused is asked twice for a literal, however many items
 * hold the field.
 */
final class FieldArgumentsTest extends TestCase
{
    private const int ITEMS = 5;

    /** @var ArrayObject<int, mixed> what the custom scalar was asked to parse */
    private ArrayObject $parsed;

    /** @var ArrayObject<int, array<array-key, mixed>> the arguments each resolver received */
    private ArrayObject $received;

    #[\Override]
    protected function setUp(): void
    {
        $this->parsed = new ArrayObject();
        $this->received = new ArrayObject();
    }

    /** @return iterable<string, array{Closure(mixed): mixed}> */
    public static function immutableValues(): iterable
    {
        yield 'a string' => [static fn(mixed $value): string => 'parsed ' . json_encode($value)];
        yield 'null' => [static fn(mixed $value): null => null];
        yield 'an enum case' => [static fn(mixed $value): OperationType => OperationType::Query];
        yield 'an array of them' => [static fn(mixed $value): array => ['a' => [$value, 1.5, true, null], 'b' => OperationType::Query]];
    }

    /** @param Closure(mixed): mixed $parser */
    #[Test]
    #[DataProvider('immutableValues')]
    public function anImmutableValueIsCoercedOncePerExecution(Closure $parser): void
    {
        $result = $this->execute($parser, [self::things(['values' => ['x', 'y']])]);

        self::assertSame([], $result);
        self::assertSame(['x', 'y', 'x', 'y'], $this->parsed->getArrayCopy());
        self::assertSame(array_fill(0, self::ITEMS, ['values' => [$parser('x'), $parser('y')], 'size' => 1]), $this->received->getArrayCopy());
    }

    /** @return iterable<string, array{Closure(mixed): mixed}> */
    public static function mutableValues(): iterable
    {
        yield 'an object' => [static fn(mixed $value): DateTime => new DateTime('2026-01-01')];
        yield 'an object inside an array' => [static fn(mixed $value): array => [1, ['at' => new DateTime('2026-01-01')], 2]];
        yield 'a resource' => [static fn(mixed $value): mixed => fopen('php://memory', 'r+')];
    }

    /** @param Closure(mixed): mixed $parser */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('mutableValues')]
    public function noResolverReceivesTheMutableValueOfAnotherOne(Closure $parser): void
    {
        $this->execute($parser, [self::things(['values' => ['x', 'y']])]);

        $mutable = [];
        $values = array_column($this->received->getArrayCopy(), 'values');
        array_walk_recursive($values, static function (mixed $value) use (&$mutable): void {
            if (is_object($value) || is_resource($value)) {
                self::assertNotContains($value, $mutable);
                $mutable[] = $value;
            }
        });

        self::assertCount(2 * self::ITEMS, $mutable);
        self::assertCount(2 + 2 * self::ITEMS, $this->parsed);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMutableValueBeforeAnImmutableOneIsStillNotShared(): void
    {
        $this->execute(static fn(mixed $value): mixed => $value === 'object' ? new DateTime() : $value, [self::things(['values' => ['object', 'plain']])]);

        self::assertCount(2 + 2 * self::ITEMS, $this->parsed);
        self::assertNotSame($this->received[0], $this->received[1]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResolverThatChangesItsArgumentsChangesNoOtherOnes(): void
    {
        $this->execute(static fn(mixed $value): mixed => $value, [self::things(['values' => ['x']])], change: static function (array &$arguments): void {
            $arguments['size'] = 99;
        });

        self::assertSame(array_fill(0, self::ITEMS, ['values' => ['x'], 'size' => 1]), $this->received->getArrayCopy());
    }

    /** Every item receives the same coerced variable, an object included; only the literals around it are reused. */
    #[Test]
    public function anObjectOfAVariableDoesNotRepeatTheLiteralsAroundIt(): void
    {
        $this->execute(
            static fn(mixed $value): mixed => $value === 'object' ? new DateTime() : $value,
            [self::things(['values' => ['x', new Variable('v')]])],
            [new VariableDefinition('v', 'Custom')],
            ['v' => 'object'],
        );

        self::assertSame(['x', 'object', 'x'], $this->parsed->getArrayCopy());
        self::assertContainsOnlyInstancesOf(DateTime::class, array_map(static fn(array $arguments): mixed => is_array($arguments['values']) ? end($arguments['values']) : null, $this->received->getArrayCopy()));
        self::assertSame($this->received[0], $this->received[self::ITEMS - 1]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function eachExecutionUsesItsOwnVariables(): void
    {
        $executor = $this->executor(static fn(mixed $value): mixed => $value);
        $operation = new Operation(OperationType::Query, [self::things(['values' => ['x', new Variable('v')]])], variables: [new VariableDefinition('v', 'Custom')]);

        foreach (['first', 'second'] as $value) {
            $executor->execute($operation, ['v' => $value]);
        }

        self::assertSame(
            [...array_fill(0, self::ITEMS, ['values' => ['x', 'first'], 'size' => 1]), ...array_fill(0, self::ITEMS, ['values' => ['x', 'second'], 'size' => 1])],
            $this->received->getArrayCopy(),
        );
    }

    #[Test]
    public function fieldsOfOneNameKeepTheirOwnArguments(): void
    {
        $things = new Field('things', selectionSet: [new Field('thing', ['size' => 2], alias: 'two'), new Field('thing', ['size' => 3], alias: 'three'), new Field('thing')]);

        $this->execute(static fn(mixed $value): mixed => $value, [$things]);

        self::assertSame([2, 3, 1, 2, 3, 1], array_column(array_slice($this->received->getArrayCopy(), 0, 6), 'size'));
    }

    /** A parser that expands named fragments gives one field to several types: each has its own defaults. */
    #[Test]
    public function aFieldSharedByTwoTypesTakesTheDefaultsOfEach(): void
    {
        $type = static fn(string $name, int $default): ObjectType => new ObjectType($name, [new FieldDefinition('size', 'Int', [new Argument('unit', 'Int', defaultValue: $default)], resolver: static fn(mixed $source, array $arguments): mixed => $arguments['unit'])]);
        $either = new UnionType('Either', [$type('Small', 1), $type('Large', 1000)], resolveType: static fn(mixed $value): mixed => $value);
        $executor = new Executor(new Schema(new ObjectType('Query', [new FieldDefinition('all', new ListType($either), resolver: static fn(): array => ['Small', 'Large', 'Small'])])));
        $shared = new Field('size');

        $result = $executor->execute(new Operation(OperationType::Query, [new Field('all', selectionSet: [new InlineFragment([$shared], 'Small'), new InlineFragment([$shared], 'Large')])]));

        self::assertSame(['all' => [['size' => 1], ['size' => 1000], ['size' => 1]]], $result->data);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedCoercionIsReportedAtEachItemAndRunsOnce(): void
    {
        $reported = [];
        $errors = $this->execute(
            static fn(mixed $value): mixed => $value,
            [self::things(['rows' => [['value' => 'x', 'size' => 1], ['value' => 'y', 'size' => new Variable('v')]]])],
            [new VariableDefinition('v', 'Int', defaultValue: 1)],
            ['v' => null],
            onError: static function (Throwable $error, array $path) use (&$reported): void {
                $reported[] = [$error->getMessage(), $path];
            },
        );
        $paths = array_map(static fn(int $index): array => ['things', $index, 'thing'], range(0, self::ITEMS - 1));

        self::assertSame(['x', 'y', 'x', 'y'], $this->parsed->getArrayCopy());
        self::assertCount(0, $this->received);
        self::assertSame($paths, array_map(static fn(GraphQLError $error): array => $error->path, $errors));
        self::assertSame($paths, array_column($reported, 1));
        self::assertCount(1, array_unique(array_column($reported, 0)));

        foreach ($errors as $error) {
            self::assertStringStartsWith('Argument "rows" has invalid value {value: "y", size: $v}; Field "size"', $error->message);
            self::assertSame(['code' => GraphQLError::BAD_USER_INPUT], $error->extensions);
        }
    }

    /** @param array<string, mixed> $arguments */
    private static function things(array $arguments): Field
    {
        return new Field('things', selectionSet: [new Field('thing', $arguments)]);
    }

    /**
     * @param Closure(mixed): mixed $parser
     * @param list<Field> $selections
     * @param list<VariableDefinition> $variables
     * @param array<string, mixed> $values
     *
     * @return list<GraphQLError>
     */
    private function execute(Closure $parser, array $selections, array $variables = [], array $values = [], ?Closure $onError = null, ?Closure $change = null): array
    {
        return $this->executor($parser, $onError, $change)->execute(new Operation(OperationType::Query, $selections, variables: $variables), $values)->errors;
    }

    private function executor(Closure $parser, ?Closure $onError = null, ?Closure $change = null): Executor
    {
        $custom = new ScalarType('Custom', static fn(mixed $value): mixed => $value, function (mixed $value) use ($parser): mixed {
            $this->parsed->append($value);

            return $parser($value);
        });
        $row = new InputObjectType('Row', [new Argument('value', $custom), new Argument('size', new NonNullType('Int'))]);
        $thing = new ObjectType('Thing', [new FieldDefinition(
            'thing',
            'String',
            [new Argument('values', new ListType($custom)), new Argument('rows', new ListType($row)), new Argument('size', 'Int', defaultValue: 1)],
            resolver: function (mixed $source, array $arguments) use ($change): string {
                $this->received->append($arguments);

                if ($change !== null) {
                    $change($arguments);
                }

                return 'ok';
            },
        )]);

        return new Executor(new Schema(new ObjectType('Query', [new FieldDefinition('things', new ListType($thing), resolver: static fn(): array => array_fill(0, self::ITEMS, []))])), onError: $onError);
    }
}
