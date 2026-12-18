<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Validation;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Exception\InvalidSettingException;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Validation\LimitChecker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LimitCheckerTest extends TestCase
{
    #[Test]
    public function theDefaultsAreFifteenLevelsAndAThousandFields(): void
    {
        $limits = new ExecutionLimits();

        self::assertSame(15, $limits->maxDepth);
        self::assertSame(1000, $limits->maxFields);
    }

    #[Test]
    public function limitsBelowOneAreRejected(): void
    {
        foreach ([[0, 10, 'maxDepth must be at least 1', 0], [10, -2, 'maxFields must be at least 1', -2]] as [$depth, $fields, $message, $refused]) {
            try {
                new ExecutionLimits(maxDepth: $depth, maxFields: $fields);
                self::fail('expected an InvalidSettingException');
            } catch (InvalidSettingException $error) {
                self::assertStringContainsString($message, $error->getMessage());
                self::assertSame($refused, $error->value);
            }
        }

        self::assertSame(1, (new ExecutionLimits(maxDepth: 1, maxFields: 1))->maxFields);
    }

    #[Test]
    public function anOperationAtTheDepthLimitPasses(): void
    {
        self::assertSame([], self::check(self::nested(3), maxDepth: 3));
        self::assertSame(['The operation nests fields more than 2 levels deep.'], self::check(self::nested(3), maxDepth: 2));
        self::assertSame(['The operation nests fields more than 1 levels deep.'], self::check(self::nested(2), maxDepth: 1));
    }

    #[Test]
    public function inlineFragmentsAddNoLevel(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new InlineFragment([new InlineFragment([new Field('b')])])])]);

        self::assertSame([], self::check($operation, maxDepth: 2));
        self::assertSame(['The operation nests fields more than 1 levels deep.'], self::check($operation, maxDepth: 1));
    }

    #[Test]
    public function theDeepestBranchCounts(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('shallow'), new Field('a', selectionSet: [new Field('b', selectionSet: [new Field('c')])]), new Field('also')]);

        self::assertSame(['The operation nests fields more than 2 levels deep.'], self::check($operation, maxDepth: 2));
    }

    #[Test]
    public function everyFieldSelectionCountsTowardsTheSizeLimit(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new Field('b'), new InlineFragment([new Field('c')])]), new Field('d')]);

        self::assertSame([], self::check($operation, maxFields: 4));
        self::assertSame(['The operation selects more than 3 fields.'], self::check($operation, maxFields: 3));
    }

    #[Test]
    public function bothLimitsAreReportedTogether(): void
    {
        $operation = new Operation(OperationType::Query, [new Field('a', selectionSet: [new Field('b', selectionSet: [new Field('c')])]), new Field('d'), new Field('e')]);

        self::assertSame(['The operation nests fields more than 1 levels deep.', 'The operation selects more than 1 fields.'], self::check($operation, maxDepth: 1, maxFields: 1));
    }

    #[Test]
    public function aHugeOperationIsMeasuredOnlyUpToTheLimits(): void
    {
        $operation = self::nested(5000);

        self::assertSame(['The operation nests fields more than 15 levels deep.'], self::check($operation));
    }

    #[Test]
    public function aWideOperationStopsCountingPastTheLimit(): void
    {
        $fields = [];

        for ($index = 0; $index < 3000; ++$index) {
            $fields[] = new Field('f' . $index);
        }

        self::assertSame(['The operation selects more than 1000 fields.'], self::check(new Operation(OperationType::Query, $fields)));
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
    private static function check(Operation $operation, int $maxDepth = 15, int $maxFields = 1000): array
    {
        return array_map(static fn(GraphQLError $error): string => $error->message, (new LimitChecker(new ExecutionLimits(maxDepth: $maxDepth, maxFields: $maxFields)))->check($operation));
    }
}
