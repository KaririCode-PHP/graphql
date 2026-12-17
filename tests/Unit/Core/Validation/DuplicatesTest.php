<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Validation;

use KaririCode\GraphQL\Core\Validation\Duplicates;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DuplicatesTest extends TestCase
{
    #[Test]
    public function eachRepeatedNameIsReportedOnceInFirstOccurrenceOrder(): void
    {
        self::assertSame(['b', 'a'], Duplicates::of(['b', 'a', 'c', 'a', 'b', 'b']));
        self::assertSame([], Duplicates::of(['a', 'b', 'c']));
        self::assertSame([], Duplicates::of([]));
    }
}
