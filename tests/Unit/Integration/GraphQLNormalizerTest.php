<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Integration;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Integration\GraphQLNormalizer;
use PHPUnit\Framework\TestCase;

final class GraphQLNormalizerTest extends TestCase
{
    // ── canNormalize ──────────────────────────────────────────────────

    public function testCanNormalizeWithProperty(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public OperationType $operationType = OperationType::Query;
        };

        self::assertTrue($normalizer->canNormalize($request));
    }

    public function testCanNormalizeWithMethod(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public function operationType(): OperationType
            {
                return OperationType::Mutation;
            }
        };

        self::assertTrue($normalizer->canNormalize($request));
    }

    public function testCannotNormalizeUnrelatedObject(): void
    {
        $normalizer = new GraphQLNormalizer();

        self::assertFalse($normalizer->canNormalize(new \stdClass()));
    }

    public function testCannotNormalizePropertyWithWrongType(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public string $operationType = 'query';
        };

        self::assertFalse($normalizer->canNormalize($request));
    }

    // ── normalize ─────────────────────────────────────────────────────

    public function testNormalizeQueryFromProperty(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public OperationType $operationType = OperationType::Query;
        };

        $result = $normalizer->normalize($request);

        self::assertSame('GRAPHQL_QUERY', $result->method);
        self::assertSame('/graphql', $result->uri);
        self::assertSame($request, $result->original);
    }

    public function testNormalizeMutationFromProperty(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public OperationType $operationType = OperationType::Mutation;
        };

        $result = $normalizer->normalize($request);

        self::assertSame('GRAPHQL_MUTATION', $result->method);
    }

    public function testNormalizeSubscriptionFromProperty(): void
    {
        $normalizer = new GraphQLNormalizer();
        $request = new class {
            public OperationType $operationType = OperationType::Subscription;
        };

        $result = $normalizer->normalize($request);

        self::assertSame('GRAPHQL_SUBSCRIPTION', $result->method);
    }

    public function testCustomEndpoint(): void
    {
        $normalizer = new GraphQLNormalizer('/api/v2/graphql');
        $request = new class {
            public OperationType $operationType = OperationType::Query;
        };

        $result = $normalizer->normalize($request);

        self::assertSame('/api/v2/graphql', $result->uri);
    }
}
