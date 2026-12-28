<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ProtocolException;

// ── Exception: EmptySelectionSetException ────────────────────────────
// A selection set of the document is empty (code 2631).
// ─────────────────────────────────────────────────────────────────────

/**
 * An operation, inline fragment or field whose selection set is empty,
 * which the GraphQL grammar does not allow.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code GQL_2631
 * (GqlCode::EmptySelectionSet). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * InvalidOperationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * ```php
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Enum\OperationType;
 * use KaririCode\GraphQL\Exception\EmptySelectionSetException;
 * use KaririCode\GraphQL\Exception\GqlCode;
 *
 * try {
 *     new Operation(OperationType::Query, selectionSet: []);
 * } catch (EmptySelectionSetException $refused) {
 *     assert($refused->errorCode === GqlCode::EmptySelectionSet);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §2.4 (selection sets); KaririCode
 * Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class EmptySelectionSetException extends ProtocolException implements InvalidOperationException
{
    /** The name of the field; empty when the rule is not about one. */
    public private(set) string $field = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::EmptySelectionSet, message: $message);
    }

    public static function ofOperation(): self
    {
        return new self('The selection set of the operation is empty; GraphQL requires at least one selection.');
    }

    public static function ofInlineFragment(): self
    {
        return new self('The selection set of an inline fragment is empty; GraphQL requires at least one selection.');
    }

    public static function ofField(string $field): self
    {
        $failure = new self('The selection set of a field is empty; GraphQL requires at least one selection.');
        $failure->field = $field;

        return $failure;
    }
}
