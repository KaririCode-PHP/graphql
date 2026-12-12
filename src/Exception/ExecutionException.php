<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: ExecutionException ────────────────────────────────────
// Application code broke a contract the executor relies on (2650).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports application code that broke a contract of the executor, such
 * as a DataLoader batch function that did not return an array. It is
 * not ClientSafe: the response carries "Internal server error." and the
 * exception reaches the executor's onError callback.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ExecutionException::invalidBatchResult('string');
 *
 * References: ADR-005; ADR-006.
 *
 * @api
 */
final class ExecutionException extends RuntimeException implements GraphQLException
{
    public static function invalidBatchResult(string $type): self
    {
        return new self(GqlCode::InvalidBatchResult, "A DataLoader batch function returned {$type}; it must return an array keyed by the requested keys.");
    }
}
