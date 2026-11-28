<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Type;

use KaririCode\GraphQL\Type\EnumType;
use PHPUnit\Framework\TestCase;

final class EnumTypeTest extends TestCase
{
    public function testConstruction(): void
    {
        $type = new EnumType('Status', [
            'ACTIVE' => ['description' => 'Active'],
            'INACTIVE' => [],
            'DEPRECATED' => ['deprecationReason' => 'Use INACTIVE'],
        ]);

        $this->assertSame('Status', $type->name);
        $this->assertCount(3, $type->values);
    }

    public function testHasValue(): void
    {
        $type = new EnumType('Status', ['ACTIVE' => [], 'INACTIVE' => []]);
        $this->assertTrue($type->hasValue('ACTIVE'));
        $this->assertFalse($type->hasValue('UNKNOWN'));
    }

    public function testValueNames(): void
    {
        $type = new EnumType('Status', ['ACTIVE' => [], 'INACTIVE' => []]);
        $this->assertSame(['ACTIVE', 'INACTIVE'], $type->valueNames());
    }

    public function testIsDeprecated(): void
    {
        $type = new EnumType('Status', [
            'ACTIVE' => [],
            'OLD' => ['deprecationReason' => 'Use ACTIVE'],
        ]);
        $this->assertFalse($type->isDeprecated('ACTIVE'));
        $this->assertTrue($type->isDeprecated('OLD'));
    }
}
