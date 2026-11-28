<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Execution;

use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Execution\QueryExecutor;
use KaririCode\GraphQL\Schema\GraphQLSchema;
use KaririCode\GraphQL\Type\ListType;
use KaririCode\GraphQL\Type\NonNullType;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class QueryExecutorTest extends TestCase
{
    public function testSimpleQuery(): void
    {
        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'hello' => new FieldDefinition(
                    'hello', 'String',
                    resolver: fn () => 'world',
                ),
            ]),
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['hello' => true],
        );

        $this->assertFalse($result->hasErrors());
        $this->assertSame(['hello' => 'world'], $result->data);
    }

    public function testNestedObjectResolution(): void
    {
        $userType = new ObjectType('User', [
            'name' => new FieldDefinition('name', 'String'),
        ]);

        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'user' => new FieldDefinition(
                    'user', 'User',
                    resolver: fn () => ['name' => 'Alice'],
                ),
            ]),
            types: ['User' => $userType],
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['user' => ['name' => true]],
        );

        $this->assertFalse($result->hasErrors());
        $this->assertSame(['user' => ['name' => 'Alice']], $result->data);
    }

    public function testMissingFieldProducesError(): void
    {
        $schema = new GraphQLSchema(new ObjectType('Query', [
            'hello' => new FieldDefinition('hello', 'String', resolver: fn () => 'hi'),
        ]));

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['nonexistent' => true],
        );

        $this->assertTrue($result->hasErrors());
    }

    public function testUnsupportedOperationReturnsError(): void
    {
        $schema = new GraphQLSchema(new ObjectType('Query', [
            'hello' => new FieldDefinition('hello', 'String', resolver: fn () => 'hi'),
        ]));

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(OperationType::Mutation, ['setName' => true]);
        $this->assertTrue($result->hasErrors());
        $this->assertFalse($result->hasData());
    }

    public function testMaxDepthExceeded(): void
    {
        $schema = new GraphQLSchema(new ObjectType('Query', [
            'hello' => new FieldDefinition('hello', 'String', resolver: fn () => 'hi'),
        ]));

        $executor = new QueryExecutor($schema, maxDepth: 0);
        $result = $executor->execute(OperationType::Query, ['hello' => true]);
        $this->assertTrue($result->hasErrors());
    }

    public function testDefaultResolverFromArray(): void
    {
        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'greeting' => new FieldDefinition('greeting', 'String'),
            ]),
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['greeting' => true],
            rootValue: ['greeting' => 'Olá'],
        );

        $this->assertSame(['greeting' => 'Olá'], $result->data);
    }

    // ── Wrapper Type Unwrapping (regression: method_exists→property_exists)

    public function testNestedResolutionThroughNonNullWrapper(): void
    {
        $userType = new ObjectType('User', [
            'name' => new FieldDefinition('name', 'String'),
        ]);

        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'user' => new FieldDefinition(
                    'user',
                    new NonNullType('User'),
                    resolver: fn () => ['name' => 'Bob'],
                ),
            ]),
            types: ['User' => $userType],
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['user' => ['name' => true]],
        );

        $this->assertFalse($result->hasErrors());
        $this->assertSame(['user' => ['name' => 'Bob']], $result->data);
    }

    public function testNestedResolutionThroughListWrapper(): void
    {
        $itemType = new ObjectType('Item', [
            'title' => new FieldDefinition('title', 'String'),
        ]);

        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'item' => new FieldDefinition(
                    'item',
                    new ListType('Item'),
                    resolver: fn () => ['title' => 'Book'],
                ),
            ]),
            types: ['Item' => $itemType],
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['item' => ['title' => true]],
        );

        $this->assertFalse($result->hasErrors());
        $this->assertSame(['item' => ['title' => 'Book']], $result->data);
    }

    public function testNestedResolutionThroughDoubleWrapper(): void
    {
        $nodeType = new ObjectType('Node', [
            'id' => new FieldDefinition('id', 'String'),
        ]);

        // NonNull(List(Node)) — two levels of wrapping
        $schema = new GraphQLSchema(
            new ObjectType('Query', [
                'node' => new FieldDefinition(
                    'node',
                    new NonNullType(new ListType('Node')),
                    resolver: fn () => ['id' => 'n-1'],
                ),
            ]),
            types: ['Node' => $nodeType],
        );

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['node' => ['id' => true]],
        );

        $this->assertFalse($result->hasErrors());
        $this->assertSame(['node' => ['id' => 'n-1']], $result->data);
    }

    public function testResolverExceptionCapturedAsError(): void
    {
        $schema = new GraphQLSchema(new ObjectType('Query', [
            'fail' => new FieldDefinition('fail', 'String',
                resolver: fn () => throw new \RuntimeException('boom'),
            ),
        ]));

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(OperationType::Query, ['fail' => true]);

        $this->assertTrue($result->hasErrors());
        $this->assertNull($result->data['fail']);
    }

    public function testVariablesPassedToContext(): void
    {
        $schema = new GraphQLSchema(new ObjectType('Query', [
            'echo' => new FieldDefinition('echo', 'String',
                resolver: fn ($root, $args, $ctx) => $ctx->variables['msg'] ?? 'none',
            ),
        ]));

        $executor = new QueryExecutor($schema);
        $result = $executor->execute(
            OperationType::Query,
            ['echo' => true],
            variables: ['msg' => 'hello'],
        );

        $this->assertSame(['echo' => 'hello'], $result->data);
    }
}
