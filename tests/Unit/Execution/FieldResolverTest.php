<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Execution;

use KaririCode\GraphQL\Definition\FieldDefinition;
use KaririCode\GraphQL\Execution\ExecutionContext;
use KaririCode\GraphQL\Execution\FieldResolver;
use KaririCode\GraphQL\Execution\ResolveInfo;
use KaririCode\GraphQL\Schema\GraphQLSchema;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class FieldResolverTest extends TestCase
{
    private FieldResolver $resolver;
    private ExecutionContext $context;

    protected function setUp(): void
    {
        $this->resolver = new FieldResolver();
        $this->context = new ExecutionContext(
            new GraphQLSchema(new ObjectType('Query', [])),
        );
    }

    // ── Explicit Resolver ─────────────────────────────────────────────

    public function testExplicitResolverTakesPrecedence(): void
    {
        $field = new FieldDefinition('name', 'String',
            resolver: fn () => 'from-resolver',
        );

        $result = $this->resolver->resolveField(
            ['name' => 'from-array'],
            $field,
            [],
            $this->context,
            new ResolveInfo('name', 'String', 'Query', ['name']),
        );

        self::assertSame('from-resolver', $result);
    }

    public function testExplicitResolverReceivesArguments(): void
    {
        $field = new FieldDefinition('greet', 'String',
            resolver: fn ($root, $args) => "Hello {$args['who']}",
        );

        $result = $this->resolver->resolveField(
            null,
            $field,
            ['who' => 'World'],
            $this->context,
            new ResolveInfo('greet', 'String', 'Query', ['greet']),
        );

        self::assertSame('Hello World', $result);
    }

    public function testExplicitResolverReceivesContextAndInfo(): void
    {
        $field = new FieldDefinition('check', 'String',
            resolver: fn ($root, $args, $ctx, $info) => $info->parentType . '.' . $info->fieldName,
        );

        $result = $this->resolver->resolveField(
            null,
            $field,
            [],
            $this->context,
            new ResolveInfo('check', 'String', 'Query', ['check']),
        );

        self::assertSame('Query.check', $result);
    }

    // ── Default Resolver: Array ───────────────────────────────────────

    public function testDefaultResolverFromArray(): void
    {
        $field = new FieldDefinition('title', 'String');

        $result = $this->resolver->resolveField(
            ['title' => 'Book Title'],
            $field,
            [],
            $this->context,
            new ResolveInfo('title', 'String', 'Query', ['title']),
        );

        self::assertSame('Book Title', $result);
    }

    public function testDefaultResolverReturnsNullForMissingArrayKey(): void
    {
        $field = new FieldDefinition('missing', 'String');

        $result = $this->resolver->resolveField(
            ['other' => 'value'],
            $field,
            [],
            $this->context,
            new ResolveInfo('missing', 'String', 'Query', ['missing']),
        );

        self::assertNull($result);
    }

    // ── Default Resolver: Object ──────────────────────────────────────

    public function testDefaultResolverFromObjectProperty(): void
    {
        $obj = new class {
            public string $title = 'Object Title';
        };

        $field = new FieldDefinition('title', 'String');

        $result = $this->resolver->resolveField(
            $obj,
            $field,
            [],
            $this->context,
            new ResolveInfo('title', 'String', 'Query', ['title']),
        );

        self::assertSame('Object Title', $result);
    }

    public function testDefaultResolverFromGetterMethod(): void
    {
        $obj = new class {
            public function getTitle(): string { return 'Getter Title'; }
        };

        $field = new FieldDefinition('title', 'String');

        $result = $this->resolver->resolveField(
            $obj,
            $field,
            [],
            $this->context,
            new ResolveInfo('title', 'String', 'Query', ['title']),
        );

        self::assertSame('Getter Title', $result);
    }

    // ── Null Root ─────────────────────────────────────────────────────

    public function testDefaultResolverReturnsNullForNullRoot(): void
    {
        $field = new FieldDefinition('anything', 'String');

        $result = $this->resolver->resolveField(
            null,
            $field,
            [],
            $this->context,
            new ResolveInfo('anything', 'String', 'Query', ['anything']),
        );

        self::assertNull($result);
    }
}
