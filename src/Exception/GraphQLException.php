<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: GraphQLException ──────────────────────────────────────
// Marks every exception kariricode/graphql throws.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a caller catch whatever this package throws with one type, while
 * each concrete exception also belongs to one kariricode/contract family
 * (Configuration, Validation or Protocol) through its kariricode/exception
 * base.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $schema = new Schema(query: $query, types: $types);
 *     } catch (GraphQLException $e) {
 *         $code = $e->errorCode; // a GqlCode case
 *     }
 *
 * References: ADR-004.
 *
 * @api
 */
interface GraphQLException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
