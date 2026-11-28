<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Enum;

use KaririCode\GraphQL\Enum\OperationType;
use PHPUnit\Framework\TestCase;

final class OperationTypeTest extends TestCase
{
    public function testCaseCount(): void
    {
        $this->assertCount(3, OperationType::cases());
    }

    public function testRouterMethod(): void
    {
        $this->assertSame('GRAPHQL_QUERY', OperationType::Query->routerMethod());
        $this->assertSame('GRAPHQL_MUTATION', OperationType::Mutation->routerMethod());
        $this->assertSame('GRAPHQL_SUBSCRIPTION', OperationType::Subscription->routerMethod());
    }

    public function testSdlKeyword(): void
    {
        $this->assertSame('query', OperationType::Query->sdlKeyword());
        $this->assertSame('mutation', OperationType::Mutation->sdlKeyword());
        $this->assertSame('subscription', OperationType::Subscription->sdlKeyword());
    }

    public function testHasSideEffects(): void
    {
        $this->assertFalse(OperationType::Query->hasSideEffects());
        $this->assertTrue(OperationType::Mutation->hasSideEffects());
        $this->assertTrue(OperationType::Subscription->hasSideEffects());
    }

    public function testIsSingleResult(): void
    {
        $this->assertTrue(OperationType::Query->isSingleResult());
        $this->assertTrue(OperationType::Mutation->isSingleResult());
        $this->assertFalse(OperationType::Subscription->isSingleResult());
    }

    public function testFromSdlKeyword(): void
    {
        $this->assertSame(OperationType::Query, OperationType::fromSdlKeyword('query'));
        $this->assertSame(OperationType::Mutation, OperationType::fromSdlKeyword('MUTATION'));
        $this->assertNull(OperationType::fromSdlKeyword('unknown'));
    }
}
