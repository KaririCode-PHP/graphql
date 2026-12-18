<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NestedNonNullException ────────────────────────────────
// A non-null type wraps another non-null type (code 2612).
// ─────────────────────────────────────────────────────────────────────

/**
 * A non-null type that wraps another non-null type.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2612
 * (GqlCode::NestedNonNull). Its private constructor fixes the code; each
 * named constructor states one rule. It implements SchemaException, so a
 * catch of that name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * what the schema defines, never a value of a request.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new NonNullType(new NonNullType('ID'));   // NestedNonNullException GQL_2612
 *
 * References: GraphQL October 2021 §3.11 (non-null); KaririCode
 * Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class NestedNonNullException extends ConfigurationBase implements SchemaException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::NestedNonNull, message: $message);
    }

    public static function wrapped(): self
    {
        return new self('A non-null type cannot wrap another non-null type.');
    }
}
