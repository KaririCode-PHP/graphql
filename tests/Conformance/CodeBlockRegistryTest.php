<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\GraphQL\Exception\GqlCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * GqlCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-004).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    private const int FIRST = 2600;

    private const int LAST = 2699;

    #[Test]
    public function gqlCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(GqlCode::class);

        self::assertSame('GQL', $table->prefix);
        self::assertSame([self::FIRST, self::LAST], [$table->block->first, $table->block->last]);
    }

    /**
     * The registry lists the block and the prefix as this package's claim,
     * from kariricode/exception 2.0.3 on, and no other row overlaps them.
     */
    #[Test]
    public function theRegistryLeavesTheBlockToThisPackage(): void
    {
        $registry = file(self::REGISTRY, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($registry);
        $rows = 0;
        $claims = 0;

        foreach ($registry as $line) {
            if (preg_match('/\A\| (\d{4})–(\d{4}) \| ([A-Z0-9—]+) \| ([^|]+?) \| (released|claimed|proposed|reserved) \|/u', $line, $row) !== 1) {
                continue;
            }

            ++$rows;
            $overlaps = (int) $row[1] <= self::LAST && (int) $row[2] >= self::FIRST;
            $ours = $row[4] === 'kariricode/graphql';

            if ($ours) {
                self::assertSame([(string) self::FIRST, (string) self::LAST, 'GQL'], [$row[1], $row[2], $row[3]], $line);
                self::assertContains($row[5], ['claimed', 'released'], $line);
                ++$claims;
            }

            self::assertFalse($overlaps && !$ours, 'block taken by ' . $row[4]);
            self::assertFalse(!$ours && $row[3] === 'GQL', 'prefix GQL taken by ' . $row[4]);
        }

        self::assertGreaterThan(30, $rows, 'the registry table was read');
        self::assertSame(1, $claims, 'the registry lists the block for kariricode/graphql');
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'type system' => [2600, 2629],
            'operation model' => [2630, 2639],
            'coercion' => [2640, 2649],
            'execution' => [2650, 2659],
            'router normalizer' => [2680, 2689],
            'settings' => [2690, 2699],
        ];

        foreach (GqlCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
