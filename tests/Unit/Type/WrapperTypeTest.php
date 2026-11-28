<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Type;

use KaririCode\GraphQL\Type\ListType;
use KaririCode\GraphQL\Type\NonNullType;
use PHPUnit\Framework\TestCase;

final class WrapperTypeTest extends TestCase
{
    public function testListTypeWrapsString(): void
    {
        $list = new ListType('String');
        $this->assertSame('String', $list->ofType);
    }

    public function testNonNullTypeWrapsString(): void
    {
        $nonNull = new NonNullType('String');
        $this->assertSame('String', $nonNull->ofType);
    }

    public function testNestedWrapping(): void
    {
        $type = new NonNullType(new ListType(new NonNullType('String')));
        $this->assertInstanceOf(ListType::class, $type->ofType);
        $this->assertInstanceOf(NonNullType::class, $type->ofType->ofType);
        $this->assertSame('String', $type->ofType->ofType->ofType);
    }
}
