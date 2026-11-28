<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Enum;

use KaririCode\GraphQL\Enum\ScalarTypeName;
use PHPUnit\Framework\TestCase;

final class ScalarTypeNameTest extends TestCase
{
    public function testCaseCount(): void
    {
        $this->assertCount(5, ScalarTypeName::cases());
    }

    public function testTypeNameMatchesCaseName(): void
    {
        foreach (ScalarTypeName::cases() as $case) {
            $this->assertSame($case->name, $case->typeName());
        }
    }

    public function testIsNumeric(): void
    {
        $this->assertTrue(ScalarTypeName::Int->isNumeric());
        $this->assertTrue(ScalarTypeName::Float->isNumeric());
        $this->assertFalse(ScalarTypeName::String->isNumeric());
        $this->assertFalse(ScalarTypeName::Boolean->isNumeric());
        $this->assertFalse(ScalarTypeName::ID->isNumeric());
    }

    public function testPhpType(): void
    {
        $this->assertSame('int', ScalarTypeName::Int->phpType());
        $this->assertSame('float', ScalarTypeName::Float->phpType());
        $this->assertSame('string', ScalarTypeName::String->phpType());
        $this->assertSame('bool', ScalarTypeName::Boolean->phpType());
        $this->assertSame('string', ScalarTypeName::ID->phpType());
    }

    public function testTryFromNameValid(): void
    {
        $this->assertSame(ScalarTypeName::Int, ScalarTypeName::tryFromName('Int'));
        $this->assertSame(ScalarTypeName::ID, ScalarTypeName::tryFromName('ID'));
    }

    public function testTryFromNameInvalid(): void
    {
        $this->assertNull(ScalarTypeName::tryFromName('DateTime'));
        $this->assertNull(ScalarTypeName::tryFromName(''));
    }

    public function testNames(): void
    {
        $names = ScalarTypeName::names();
        $this->assertSame(['Int', 'Float', 'String', 'Boolean', 'ID'], $names);
    }
}
