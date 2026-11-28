<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Schema;

use KaririCode\GraphQL\Schema\InMemoryTypeRegistry;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class InMemoryTypeRegistryTest extends TestCase
{
    public function testBuiltInScalars(): void
    {
        $registry = new InMemoryTypeRegistry();
        $this->assertTrue($registry->has('Int'));
        $this->assertTrue($registry->has('String'));
        $this->assertTrue($registry->has('Boolean'));
        $this->assertTrue($registry->has('Float'));
        $this->assertTrue($registry->has('ID'));
    }

    public function testRegisterAndRetrieve(): void
    {
        $registry = new InMemoryTypeRegistry();
        $type = new ObjectType('User');
        $registry->register('User', $type);
        $this->assertTrue($registry->has('User'));
        $this->assertSame($type, $registry->get('User'));
    }

    public function testGetReturnsNullForMissing(): void
    {
        $registry = new InMemoryTypeRegistry();
        $this->assertNull($registry->get('NonExistent'));
    }

    public function testAllIncludesBuiltInAndCustom(): void
    {
        $registry = new InMemoryTypeRegistry();
        $registry->register('User', new ObjectType('User'));
        $all = $registry->all();
        $this->assertArrayHasKey('Int', $all);
        $this->assertArrayHasKey('User', $all);
    }
}
