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
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\GraphQLException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('user', 'Usr')]));
 * } catch (GraphQLException $refused) {
 *     assert($refused->errorCode === GqlCode::UnknownType);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-004.
 *
 * @api
 */
interface GraphQLException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
