<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Validation;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Exception\InvalidSettingException;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Directive;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Selection;
use KaririCode\GraphQL\Core\Language\Variable;
use KaririCode\GraphQL\Core\Language\VariableDefinition;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Validation\LimitChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LimitCheckerTest extends TestCase
{
    #[Test]
    public function theDefaultsAreFifteenLevelsAThousandFieldsAndAHundredThousandValues(): void
    {
        $limits = new ExecutionLimits();

        self::assertSame(15, $limits->maxDepth);
        self::assertSame(1000, $limits->maxFields);
        self::assertSame(100_000, $limits->maxValues);
    }

    #[Test]
    #[Group('fail-closed')]
    public function limitsBelowOneAreRejected(): void
    {
        foreach ([[0, 10, 10, 'maxDepth must be at least 1', 0], [10, -2, 10, 'maxFields must be at least 1', -2], [10, 10, 0, 'maxValues must be at least 1', 0]] as [$depth, $fields, $values, $message, $refused]) {
            try {
                new ExecutionLimits(maxDepth: $depth, maxFields: $fields, maxValues: $values);
                self::fail('expected an InvalidSettingException');
            } catch (InvalidSettingException $error) {
                self::assertStringContainsString($message, $error->getMessage());
                self::assertSame($refused, $error->value);
            }
        }

        self::assertSame(1, (new ExecutionLimits(maxDepth: 1, maxFields: 1, maxValues: 1))->maxValues);
    }

    #[Test]
    public function anOperationAtTheDepthLimitPasses(): void
    {
        self::assertSame([], self::check(self::nested(3), maxDepth: 3));
        self::assertSame([], self::check(self::nested(1), maxDepth: 1));
        self::assertSame(['The operation nests fields more than 2 levels deep.'], self::check(self::nested(3), maxDepth: 2));
        self::assertSame(['The operation nests fields more than 1 levels deep.'], self::check(self::nested(2), maxDepth: 1));
    }

    #[Test]
    public function inlineFragmentsAddNoFieldLevel(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new InlineFragment([new InlineFragment([new Field('b')])])])]);

        self::assertSame([], self::check($operation, maxDepth: 2));
        self::assertSame(['The operation nests fields more than 1 levels deep.'], self::check($operation, maxDepth: 1));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theDeepestBranchCounts(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('shallow'), new Field('a', selectionSet: [new Field('b', selectionSet: [new Field('c')])]), new Field('also')]);

        self::assertSame(['The operation nests fields more than 2 levels deep.'], self::check($operation, maxDepth: 2));
    }

    #[Test]
    public function everyFieldAndFragmentCountsTowardsTheSizeLimit(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new Field('b'), new InlineFragment([new Field('c')])]), new Field('d')]);

        self::assertSame([], self::check($operation, maxFields: 5));
        self::assertSame(['The operation selects more than 4 fields.'], self::check($operation, maxFields: 4));
    }

    #[Test]
    #[Group('fail-closed')]
    public function bothLimitsAreReportedTogether(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new Field('b', selectionSet: [new Field('c')])]), new Field('d'), new Field('e')]);

        self::assertSame(['The operation nests fields more than 1 levels deep.', 'The operation selects more than 1 fields.'], self::check($operation, maxDepth: 1, maxFields: 1));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHugeOperationIsMeasuredOnlyUpToTheLimits(): void
    {
        $operation = self::nested(5000);

        self::assertSame(['The operation nests fields more than 15 levels deep.'], self::check($operation));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWideOperationStopsCountingPastTheLimit(): void
    {
        $fields = [];

        for ($index = 0; $index < 3000; ++$index) {
            $fields[] = new Field('f' . $index);
        }

        self::assertSame(['The operation selects more than 1000 fields.'], self::check(new Operation(OperationType::Query, $fields)));
    }

    #[Test]
    public function oneOrTwoFragmentsAroundEachFieldPassAtTheDepthLimit(): void
    {
        $selection = new Field('leaf');

        for ($level = 1; $level < 15; ++$level) {
            $selection = new Field('level' . $level, selectionSet: [self::fragments(2, $selection)]);
        }

        self::assertSame([], self::check(new Operation(OperationType::Query, [self::fragments(2, $selection)])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function fragmentsNestedDeeperThanTwicePerLevelAreRefused(): void
    {
        $refused = ['The operation nests inline fragments more than 6 levels deep.'];

        self::assertSame([], self::check(new Operation(OperationType::Query, [self::fragments(6, new Field('a'))]), maxDepth: 3));
        self::assertSame($refused, self::check(new Operation(OperationType::Query, [self::fragments(7, new Field('a'))]), maxDepth: 3));
        self::assertSame($refused, self::check(new Operation(OperationType::Query, [self::fragments(4, new Field('a', selectionSet: [self::fragments(3, new Field('b'))]))]), maxDepth: 3));
        self::assertSame($refused, self::check(new Operation(OperationType::Query, [self::fragments(7, new Field('a')), new Field('b')]), maxDepth: 3));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHostileFragmentNestingIsRefusedWithoutFollowingIt(): void
    {
        self::assertSame(['The operation nests inline fragments more than 30 levels deep.'], self::check(new Operation(OperationType::Query, [self::fragments(5000, new Field('a'))])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function siblingFragmentsCountTowardsTheSizeLimit(): void
    {
        $siblings = static fn(int $count): Operation => new Operation(OperationType::Query, array_map(static fn(int $index): InlineFragment => new InlineFragment([new Field('f' . $index)]), range(1, $count)));

        self::assertSame([], self::check($siblings(500)));
        self::assertSame(['The operation selects more than 1000 fields.'], self::check($siblings(501)));
    }

    /** A parser that expands named fragments may share their nodes: 2^25 selections from 25 fragments. */
    #[Test]
    #[Group('fail-closed')]
    public function anOperationThatMultipliesFragmentsIsRefusedAfterTheLimit(): void
    {
        $selection = new Field('a');

        for ($level = 0; $level < 25; ++$level) {
            $selection = new InlineFragment([$selection, $selection]);
        }

        self::assertSame(['The operation selects more than 1000 fields.'], self::check(new Operation(OperationType::Query, [$selection])));
    }

    /** @return iterable<string, array{\Closure(mixed): Operation}> */
    public static function placesOfAValue(): iterable
    {
        yield 'argument of a field' => [static fn(mixed $value): Operation => new Operation(OperationType::Query, [new Field('a'), new Field('b', ['x' => 1, 'y' => $value])])];
        yield 'argument of a nested field' => [static fn(mixed $value): Operation => new Operation(OperationType::Query, [new Field('a', selectionSet: [new InlineFragment([new Field('b', ['y' => $value])])])])];
        yield 'argument of a directive on a field' => [static fn(mixed $value): Operation => new Operation(OperationType::Query, [new Field('a', directives: [new Directive('skip', ['if' => false]), new Directive('include', ['if' => $value])])])];
        yield 'argument of a directive on a fragment' => [static fn(mixed $value): Operation => new Operation(OperationType::Query, [new InlineFragment([new Field('a')], directives: [new Directive('include', ['if' => $value])])])];
        yield 'default of a variable' => [static fn(mixed $value): Operation => new Operation(OperationType::Query, [new Field('a')], variables: [new VariableDefinition('v', 'Int', defaultValue: 1), new VariableDefinition('w', 'Filter', defaultValue: $value)])];
    }

    /** @param \Closure(mixed): Operation $operation */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('placesOfAValue')]
    public function aValueNestedDeeperThanJsonDecodeReadsIsRefused(\Closure $operation): void
    {
        $value = static function (int $levels): mixed {
            $nested = 1;

            for ($level = 0; $level < $levels; ++$level) {
                $nested = $level % 2 === 0 ? [$nested] : ['first' => 1, 'and' => $nested];
            }

            return $nested;
        };

        self::assertSame([], self::check($operation($value(512))));
        self::assertSame(['The operation nests a value more than 512 levels deep.'], self::check($operation($value(513))));
        self::assertSame(['The operation nests a value more than 512 levels deep.'], self::check($operation($value(5000))));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVariableTypeWithTooManyWrappersIsRefused(): void
    {
        $operation = static function (int $wrappers): Operation {
            $type = 'Int';

            for ($count = 0; $count < $wrappers; ++$count) {
                $type = $count % 2 === 0 ? new NonNullType($type) : new ListType($type);
            }

            return new Operation(OperationType::Query, [new Field('a')], variables: [new VariableDefinition('v', 'Int'), new VariableDefinition('w', $type)]);
        };

        self::assertSame([], self::check($operation(32)));
        self::assertSame(['The operation wraps a variable type more than 32 times.'], self::check($operation(33)));
        self::assertSame(['The operation wraps a variable type more than 32 times.'], self::check($operation(5000)));
    }

    /** @return iterable<string, array{Operation, int}> */
    public static function countedValues(): iterable
    {
        $query = static fn(Selection ...$selections): Operation => new Operation(OperationType::Query, array_values($selections));

        yield 'one argument' => [$query(new Field('a', ['x' => 1])), 1];
        yield 'null and a variable' => [$query(new Field('a', ['x' => null, 'y' => new Variable('v')])), 2];
        yield 'a list and its items' => [$query(new Field('a', ['x' => [1, 2, 3]])), 4];
        yield 'an input object, its fields and theirs' => [$query(new Field('a', ['x' => ['and' => [['y' => 1], ['y' => 2]]]])), 6];
        yield 'several fields' => [$query(new Field('a', ['x' => 1]), new Field('b', ['x' => [1]], [new Field('c', ['x' => 1])])), 4];
        yield 'one directive' => [$query(new Field('a', directives: [new Directive('skip', ['if' => false])])), 2];
        yield 'two directives and their arguments' => [$query(new Field('a', directives: [new Directive('skip', ['if' => false])]), new InlineFragment([new Field('b')], directives: [new Directive('include', ['if' => [true]])])), 5];
        yield 'defaults of variables' => [new Operation(OperationType::Query, [new Field('a', ['x' => 1])], variables: [new VariableDefinition('v', 'Int'), new VariableDefinition('w', 'Int', defaultValue: 1), new VariableDefinition('z', 'Int', defaultValue: [1, 2])]), 5];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('countedValues')]
    public function anOperationWithMoreValuesThanTheLimitIsRefused(Operation $operation, int $values): void
    {
        self::assertSame([], self::check($operation, maxValues: $values));

        if ($values > 1) {
            self::assertSame(['The operation holds more than ' . ($values - 1) . ' values.'], self::check($operation, maxValues: $values - 1));
        }
    }

    /** A parser that expands named fragments may give one value to many fields: each use counts. */
    #[Test]
    #[Group('fail-closed')]
    public function aValueSharedByManyFieldsCountsForEachOfThem(): void
    {
        $shared = new Field('a', ['ids' => range(1, 199)]);
        $spread = static fn(int $count): Operation => new Operation(OperationType::Query, array_map(static fn(int $index): InlineFragment => new InlineFragment([$shared]), range(1, $count)));

        self::assertSame([], self::check($spread(500)));
        self::assertSame(['The operation selects more than 1000 fields.'], self::check($spread(501)));
        self::assertSame(['The operation holds more than 99999 values.'], self::check($spread(500), maxValues: 99_999));
    }

    #[Test]
    #[Group('fail-closed')]
    public function countingStopsAtTheLimit(): void
    {
        $wide = array_fill(0, 1_000, 1);

        for ($level = 0; $level < 20; ++$level) {
            $wide = array_fill(0, 1_000, $wide);
        }

        self::assertSame(['The operation holds more than 100000 values.'], self::check(new Operation(OperationType::Query, [new Field('a', ['x' => $wide]), new Field('b', ['x' => $wide])])));
    }

    private static function fragments(int $count, Selection $selection): Selection
    {
        for ($nested = 0; $nested < $count; ++$nested) {
            $selection = new InlineFragment([$selection]);
        }

        return $selection;
    }

    private static function nested(int $levels): Operation
    {
        $field = new Field('leaf');

        for ($level = 1; $level < $levels; ++$level) {
            $field = new Field('level' . $level, selectionSet: [$field]);
        }

        return new Operation(OperationType::Query, [$field]);
    }

    /** @return list<string> */
    private static function check(Operation $operation, int $maxDepth = 15, int $maxFields = 1000, int $maxValues = 100_000): array
    {
        return array_map(static fn(GraphQLError $error): string => $error->message, (new LimitChecker(new ExecutionLimits(maxDepth: $maxDepth, maxFields: $maxFields, maxValues: $maxValues)))->check($operation));
    }
}
