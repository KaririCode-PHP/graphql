<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

/**
 * Exception thrown during query execution.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): caught by the executor
 * and translated to GraphQL errors in the response.
 *
 * Spec V4.0: final class with static factories.
 *
 * @see https://spec.graphql.org/October2021/#sec-Errors
 */
final class ExecutionException extends GraphQLException
{
    public static function maxDepthExceeded(int $maxDepth): self
    {
        return new self("Query depth exceeds maximum allowed depth of {$maxDepth}");
    }

    public static function fieldResolutionFailed(string $field, string $type, ?\Throwable $cause = null): self
    {
        return new self(
            "Failed to resolve field '{$field}' on type '{$type}'",
            previous: $cause,
        );
    }

    public static function invalidVariableType(string $variable, string $expected): self
    {
        return new self(
            "Variable '\${$variable}' expected type '{$expected}'",
        );
    }

    public static function missingRequiredVariable(string $variable): self
    {
        return new self("Required variable '\${$variable}' was not provided");
    }
}
