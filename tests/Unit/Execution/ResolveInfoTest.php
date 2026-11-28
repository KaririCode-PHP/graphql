<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Execution;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Execution\ResolveInfo;
use PHPUnit\Framework\TestCase;

final class ResolveInfoTest extends TestCase
{
    public function testConstruction(): void
    {
        $info = new ResolveInfo('name', 'String', 'User', ['user', 'name']);
        $this->assertSame('name', $info->fieldName);
        $this->assertSame('String', $info->returnType);
        $this->assertSame('User', $info->parentType);
        $this->assertSame(OperationType::Query, $info->operation);
    }

    public function testPathString(): void
    {
        $info = new ResolveInfo('title', 'String', 'Post', ['user', 'posts', 0, 'title']);
        $this->assertSame('user.posts.0.title', $info->pathString());
    }

    public function testDepth(): void
    {
        $info = new ResolveInfo('name', 'String', 'User', ['a', 'b', 'c']);
        $this->assertSame(3, $info->depth());
    }
}
