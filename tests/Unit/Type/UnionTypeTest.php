<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Type;

use KaririCode\GraphQL\Type\UnionType;
use PHPUnit\Framework\TestCase;

final class UnionTypeTest extends TestCase
{
    public function testConstruction(): void
    {
        $union = new UnionType('SearchResult', ['User', 'Post', 'Comment']);
        $this->assertSame('SearchResult', $union->name);
        $this->assertSame(3, $union->memberCount());
    }

    public function testHasMember(): void
    {
        $union = new UnionType('Result', ['User', 'Post']);
        $this->assertTrue($union->hasMember('User'));
        $this->assertFalse($union->hasMember('Comment'));
    }
}
