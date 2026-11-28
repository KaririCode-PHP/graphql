<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Integration;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\Router\Contract\RequestNormalizer;
use KaririCode\Router\Core\NormalizedRequest;

/**
 * Bridges GraphQL requests into Router V4.1 string-based matching.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): implements the
 * {@see RequestNormalizer} contract from kariricode/router. This class
 * lives in kariricode/graphql (not in Router) so the Router package has
 * zero knowledge of GraphQL types.
 *
 * Spec V4.0: final class, zero state, pure transformation.
 *
 * Mapping convention:
 *   method → OperationType router method ("GRAPHQL_QUERY", "GRAPHQL_MUTATION")
 *   uri    → "/graphql" (single endpoint, per GraphQL convention)
 *   original → the GraphQL request object for handler-level access
 *
 * Route registration example:
 *   $router->route('GRAPHQL_QUERY', '/graphql', $handler);
 *   $router->route('GRAPHQL_MUTATION', '/graphql', $handler);
 *
 * Dependency direction: GraphQL → Router (never reversed).
 *
 * @see \KaririCode\Router\Contract\RequestNormalizer
 * @see \KaririCode\Router\Core\NormalizedRequest
 * @see https://spec.graphql.org/October2021/#sec-Overview
 */
final class GraphQLNormalizer implements RequestNormalizer
{
    public function __construct(
        private readonly string $endpoint = '/graphql',
    ) {
    }

    public function canNormalize(object $request): bool
    {
        // Accept any object that carries an OperationType
        return method_exists($request, 'operationType')
            || (property_exists($request, 'operationType')
                && $request->operationType instanceof OperationType);
    }

    public function normalize(object $request): NormalizedRequest
    {
        // Match canNormalize() priority: method first, property second
        $operation = method_exists($request, 'operationType')
            ? $request->operationType()
            : $request->operationType;

        assert($operation instanceof OperationType);

        return new NormalizedRequest(
            method: $operation->routerMethod(),
            uri: $this->endpoint,
            original: $request,
        );
    }
}
