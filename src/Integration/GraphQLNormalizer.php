<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Integration;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\UnsupportedRequestException;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\Router\Contract\RequestNormalizer;
use KaririCode\Router\Core\NormalizedRequest;
use Psr\Http\Message\ServerRequestInterface;

// ── Integration: GraphQLNormalizer ───────────────────────────────────
// Lets kariricode/router route GraphQL operations by their kind.
// ─────────────────────────────────────────────────────────────────────

/**
 * Claims a PSR-7 server request that carries a parsed Operation in the
 * request attribute named by ATTRIBUTE (set by the middleware that
 * parsed the body) and maps it to the pseudo-method of its kind,
 * GRAPHQL_QUERY, GRAPHQL_MUTATION or GRAPHQL_SUBSCRIPTION, with the
 * request path, so routes registered under those methods receive the
 * operations. A mutation is claimed only from a POST request: GraphQL
 * over HTTP forbids mutations over GET, which a link or an image could
 * trigger across sites.
 *
 * ARFA 1.3: P4 (protocol agnosticism: the router knows no GraphQL).
 * Spec V4.3.3: final, stateless; the `object` parameters are the
 * router's accepted deviation (kariricode/router ADR-002).
 *
 * Preconditions: normalize() is called for a request canNormalize()
 * accepted; anything else throws UnsupportedRequestException (2680).
 *
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: none; the request is carried in NormalizedRequest, not
 * changed.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs the application's PSR-7 ServerRequest; the package ships none
 * use KaririCode\GraphQL\Integration\GraphQLNormalizer;
 *
 * $request = $serverRequest->withAttribute(GraphQLNormalizer::ATTRIBUTE, $operation);
 * $normalizer = new GraphQLNormalizer();
 *
 * if ($normalizer->canNormalize($request)) {
 *     $normalized = $normalizer->normalize($request);   // method GRAPHQL_QUERY, the request's path
 * }
 * ```
 *
 * References: kariricode/router RequestNormalizer; GraphQL over HTTP
 * (GET and mutations); ADR-002.
 *
 * @api
 */
final class GraphQLNormalizer implements RequestNormalizer
{
    /** The request attribute that holds the parsed Operation. */
    public const string ATTRIBUTE = Operation::class;

    #[\Override]
    public function canNormalize(object $request): bool
    {
        return self::operation($request) !== null;
    }

    #[\Override]
    public function normalize(object $request): NormalizedRequest
    {
        $operation = self::operation($request);

        if ($operation === null || !$request instanceof ServerRequestInterface) {
            throw UnsupportedRequestException::notAGraphQLRequest();
        }

        $path = $request->getUri()->getPath();

        return new NormalizedRequest(method: $operation->type->routerMethod(), uri: $path === '' ? '/' : $path, original: $request);
    }

    private static function operation(object $request): ?Operation
    {
        if (!$request instanceof ServerRequestInterface) {
            return null;
        }

        $operation = $request->getAttribute(self::ATTRIBUTE);

        if (!$operation instanceof Operation) {
            return null;
        }

        return $operation->type === OperationType::Mutation && strtoupper($request->getMethod()) !== 'POST' ? null : $operation;
    }
}
