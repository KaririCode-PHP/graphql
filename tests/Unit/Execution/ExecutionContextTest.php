<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Execution;

use KaririCode\GraphQL\DataLoader\DataLoader;
use KaririCode\GraphQL\Execution\ExecutionContext;
use KaririCode\GraphQL\Schema\GraphQLSchema;
use KaririCode\GraphQL\Type\ObjectType;
use PHPUnit\Framework\TestCase;

final class ExecutionContextTest extends TestCase
{
    private ExecutionContext $context;

    protected function setUp(): void
    {
        $this->context = new ExecutionContext(
            new GraphQLSchema(new ObjectType('Query', [])),
            ['id' => '42'],
            ['root' => true],
            ['auth' => 'admin'],
        );
    }

    // ── Construction ──────────────────────────────────────────────────

    public function testAccessesVariables(): void
    {
        self::assertSame('42', $this->context->variables['id']);
    }

    public function testAccessesRootValue(): void
    {
        self::assertSame(['root' => true], $this->context->rootValue);
    }

    public function testAccessesContext(): void
    {
        self::assertSame('admin', $this->context->context['auth']);
    }

    // ── with* Immutability ────────────────────────────────────────────

    public function testWithVariablesReturnsNewInstance(): void
    {
        $new = $this->context->withVariables(['x' => 1]);

        self::assertNotSame($this->context, $new);
        self::assertSame(['x' => 1], $new->variables);
        self::assertSame(['id' => '42'], $this->context->variables);
    }

    public function testWithRootValueReturnsNewInstance(): void
    {
        $new = $this->context->withRootValue('new-root');

        self::assertNotSame($this->context, $new);
        self::assertSame('new-root', $new->rootValue);
    }

    public function testWithContextReturnsNewInstance(): void
    {
        $new = $this->context->withContext(['tenant' => 'acme']);

        self::assertNotSame($this->context, $new);
        self::assertSame(['tenant' => 'acme'], $new->context);
    }

    // ── DataLoader ────────────────────────────────────────────────────

    public function testLoaderReturnsDataLoaderFromContext(): void
    {
        $loader = new DataLoader(fn (array $keys) => array_fill_keys($keys, null));
        $ctx = new ExecutionContext(
            new GraphQLSchema(new ObjectType('Query', [])),
            context: ['users' => $loader],
        );

        self::assertSame($loader, $ctx->loader('users'));
    }

    public function testLoaderReturnsNullForMissingKey(): void
    {
        self::assertNull($this->context->loader('nonexistent'));
    }

    public function testLoaderReturnsNullForNonDataLoaderValue(): void
    {
        $ctx = new ExecutionContext(
            new GraphQLSchema(new ObjectType('Query', [])),
            context: ['notALoader' => 'string-value'],
        );

        self::assertNull($ctx->loader('notALoader'));
    }
}
