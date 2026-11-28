<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Definition;

use KaririCode\GraphQL\Definition\Argument;
use PHPUnit\Framework\TestCase;

final class ArgumentTest extends TestCase
{
    public function testRequiredArgument(): void
    {
        $arg = new Argument('id', 'ID');
        $this->assertSame('id', $arg->name);
        $this->assertSame('ID', $arg->type);
        $this->assertTrue($arg->isRequired());
        $this->assertFalse($arg->hasDefaultValue());
    }

    public function testOptionalArgument(): void
    {
        $arg = new Argument('limit', 'Int', defaultValue: 10);
        $this->assertFalse($arg->isRequired());
        $this->assertTrue($arg->hasDefaultValue());
        $this->assertSame(10, $arg->defaultValue);
    }

    public function testNullDefault(): void
    {
        $arg = new Argument('filter', 'String', defaultValue: null);
        $this->assertTrue($arg->hasDefaultValue());
        $this->assertNull($arg->defaultValue);
    }
}
