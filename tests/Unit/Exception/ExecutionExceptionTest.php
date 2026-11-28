<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Exception;

use KaririCode\GraphQL\Exception\ExecutionException;
use KaririCode\GraphQL\Exception\GraphQLException;
use PHPUnit\Framework\TestCase;

final class ExecutionExceptionTest extends TestCase
{
    public function testMaxDepthExceeded(): void
    {
        $e = ExecutionException::maxDepthExceeded(10);
        $this->assertInstanceOf(GraphQLException::class, $e);
        $this->assertStringContainsString('10', $e->getMessage());
    }

    public function testFieldResolutionFailed(): void
    {
        $cause = new \RuntimeException('db error');
        $e = ExecutionException::fieldResolutionFailed('name', 'User', $cause);
        $this->assertStringContainsString('name', $e->getMessage());
        $this->assertSame($cause, $e->getPrevious());
    }

    public function testInvalidVariableType(): void
    {
        $e = ExecutionException::invalidVariableType('userId', 'ID!');
        $this->assertStringContainsString('userId', $e->getMessage());
    }

    public function testMissingRequiredVariable(): void
    {
        $e = ExecutionException::missingRequiredVariable('name');
        $this->assertStringContainsString('name', $e->getMessage());
    }
}
