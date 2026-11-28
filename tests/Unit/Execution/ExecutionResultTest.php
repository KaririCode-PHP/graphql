<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Execution;

use KaririCode\GraphQL\Error\GraphQLError;
use KaririCode\GraphQL\Execution\ExecutionResult;
use PHPUnit\Framework\TestCase;

final class ExecutionResultTest extends TestCase
{
    public function testSuccess(): void
    {
        $result = ExecutionResult::success(['user' => ['name' => 'Alice']]);
        $this->assertTrue($result->hasData());
        $this->assertFalse($result->hasErrors());
        $this->assertSame(['data' => ['user' => ['name' => 'Alice']]], $result->toResponse());
    }

    public function testError(): void
    {
        $error = GraphQLError::create('Something failed');
        $result = ExecutionResult::error($error);
        $this->assertFalse($result->hasData());
        $this->assertTrue($result->hasErrors());
        $response = $result->toResponse();
        $this->assertArrayHasKey('errors', $response);
        $this->assertArrayNotHasKey('data', $response);
    }

    public function testPartial(): void
    {
        $result = ExecutionResult::partial(
            ['user' => ['name' => 'Alice', 'email' => null]],
            [GraphQLError::create('Email access denied')],
        );
        $this->assertTrue($result->hasData());
        $this->assertTrue($result->hasErrors());
        $response = $result->toResponse();
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('errors', $response);
    }

    public function testExtensions(): void
    {
        $result = ExecutionResult::success(
            ['hello' => 'world'],
            ['timing' => ['total' => 42]],
        );
        $response = $result->toResponse();
        $this->assertArrayHasKey('extensions', $response);
        $this->assertSame(42, $response['extensions']['timing']['total']);
    }
}
