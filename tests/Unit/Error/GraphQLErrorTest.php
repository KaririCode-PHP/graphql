<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Error;

use KaririCode\GraphQL\Error\GraphQLError;
use PHPUnit\Framework\TestCase;

final class GraphQLErrorTest extends TestCase
{
    public function testCreate(): void
    {
        $error = GraphQLError::create('Something failed', ['user', 'name']);
        $this->assertSame('Something failed', $error->message);
        $this->assertSame(['user', 'name'], $error->path);
        $this->assertSame([], $error->locations);
    }

    public function testFieldNotFound(): void
    {
        $error = GraphQLError::fieldNotFound('email', 'User', ['user', 'email']);
        $response = $error->toResponse();
        $this->assertStringContainsString('email', $response['message']);
        $this->assertSame('FIELD_NOT_FOUND', $response['extensions']['code']);
    }

    public function testValidationError(): void
    {
        $error = GraphQLError::validationError('Invalid query', [['line' => 1, 'column' => 5]]);
        $response = $error->toResponse();
        $this->assertSame('VALIDATION_ERROR', $response['extensions']['code']);
        $this->assertSame([['line' => 1, 'column' => 5]], $response['locations']);
    }

    public function testFromException(): void
    {
        $error = GraphQLError::fromException(new \RuntimeException('boom'), ['field']);
        $this->assertSame('boom', $error->message);
        $this->assertSame('INTERNAL_ERROR', $error->extensions['code']);
    }

    public function testToResponseMinimal(): void
    {
        $error = new GraphQLError('msg');
        $response = $error->toResponse();
        $this->assertSame(['message' => 'msg'], $response);
    }
}
