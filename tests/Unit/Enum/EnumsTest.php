<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Enum;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Enum\ScalarTypeName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnumsTest extends TestCase
{
    #[Test]
    public function operationTypesKnowTheirKeywordAndRouterMethod(): void
    {
        $seen = [];

        foreach (OperationType::cases() as $type) {
            $seen[$type->keyword()] = $type->routerMethod();
            self::assertSame($type, OperationType::fromKeyword($type->keyword()));
        }

        self::assertSame(['query' => 'GRAPHQL_QUERY', 'mutation' => 'GRAPHQL_MUTATION', 'subscription' => 'GRAPHQL_SUBSCRIPTION'], $seen);
        self::assertNull(OperationType::fromKeyword('Query'));
        self::assertNull(OperationType::fromKeyword(' query'));
        self::assertNull(OperationType::fromKeyword('fragment'));
    }

    #[Test]
    public function onlyMutationsRunSerially(): void
    {
        self::assertTrue(OperationType::Mutation->isSerial());
        self::assertFalse(OperationType::Query->isSerial());
        self::assertFalse(OperationType::Subscription->isSerial());
    }

    #[Test]
    public function scalarNamesResolveExactly(): void
    {
        self::assertSame(ScalarTypeName::ID, ScalarTypeName::tryFromName('ID'));
        self::assertSame(ScalarTypeName::Boolean, ScalarTypeName::tryFromName('Boolean'));
        self::assertNull(ScalarTypeName::tryFromName('id'));
        self::assertNull(ScalarTypeName::tryFromName('Date'));
    }
}
