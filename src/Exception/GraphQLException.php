<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

/**
 * Base exception for GraphQL errors.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): exceptions propagate up
 * the execution pipeline so the executor can collect partial results.
 *
 * Spec V4.0: non-final by design — extended by
 * {@see ExecutionException} for execution-specific errors.
 *
 * @see https://spec.graphql.org/October2021/#sec-Errors
 */
class GraphQLException extends \RuntimeException
{
    public static function schemaValidation(string $message): self
    {
        return new self("Schema validation error: {$message}");
    }

    public static function typeNotFound(string $typeName): self
    {
        return new self("Type '{$typeName}' not found in schema");
    }
}
