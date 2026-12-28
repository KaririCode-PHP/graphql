<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Integration;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\UnsupportedRequestException;
use KaririCode\GraphQL\Integration\GraphQLNormalizer;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use stdClass;

final class GraphQLNormalizerTest extends TestCase
{
    /** @return iterable<string, array{OperationType, string, string}> */
    public static function claimed(): iterable
    {
        yield 'query over POST' => [OperationType::Query, 'POST', 'GRAPHQL_QUERY'];
        yield 'query over GET' => [OperationType::Query, 'GET', 'GRAPHQL_QUERY'];
        yield 'mutation over POST' => [OperationType::Mutation, 'POST', 'GRAPHQL_MUTATION'];
        yield 'mutation over lowercase post' => [OperationType::Mutation, 'post', 'GRAPHQL_MUTATION'];
        yield 'subscription' => [OperationType::Subscription, 'GET', 'GRAPHQL_SUBSCRIPTION'];
    }

    #[Test]
    #[DataProvider('claimed')]
    public function operationsMapToThePseudoMethodOfTheirKind(OperationType $type, string $method, string $routerMethod): void
    {
        $request = self::request(new Operation($type, [new Field('a')]), $method, '/api/graphql');
        $normalizer = new GraphQLNormalizer();

        self::assertTrue($normalizer->canNormalize($request));
        $normalized = $normalizer->normalize($request);
        self::assertSame($routerMethod, $normalized->method);
        self::assertSame('/api/graphql', $normalized->uri);
        self::assertSame($request, $normalized->original);
    }

    #[Test]
    public function anEmptyPathBecomesTheRoot(): void
    {
        self::assertSame('/', (new GraphQLNormalizer())->normalize(self::request(new Operation(OperationType::Query, [new Field('a')]), 'POST', ''))->uri);
    }

    /** @return iterable<string, array{object}> */
    public static function refused(): iterable
    {
        yield 'mutation over GET' => [self::request(new Operation(OperationType::Mutation, [new Field('a')]), 'GET', '/graphql')];
        yield 'no operation' => [self::request(null, 'POST', '/graphql')];
        yield 'another attribute value' => [self::request('query { a }', 'POST', '/graphql')];
        yield 'not a PSR-7 request' => [new stdClass()];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refused')]
    public function otherRequestsAreLeftToOtherNormalizers(object $request): void
    {
        $normalizer = new GraphQLNormalizer();

        self::assertFalse($normalizer->canNormalize($request));

        try {
            $normalizer->normalize($request);
            self::fail('expected an UnsupportedRequestException');
        } catch (UnsupportedRequestException $error) {
            self::assertSame(GqlCode::UnsupportedRequest, $error->errorCode);
        }
    }

    private static function request(mixed $operation, string $method, string $path): ServerRequestInterface
    {
        $uri = self::createStub(UriInterface::class);
        $uri->method('getPath')->willReturn($path);
        $request = self::createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getUri')->willReturn($uri);
        $request->method('getAttribute')->willReturnCallback(static fn(string $name): mixed => $name === GraphQLNormalizer::ATTRIBUTE ? $operation : null);

        return $request;
    }
}
