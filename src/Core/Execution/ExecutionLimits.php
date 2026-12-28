<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Exception\InvalidSettingException;

// ── Execution: ExecutionLimits ───────────────────────────────────────
// How deep and how large an operation may be.
// ─────────────────────────────────────────────────────────────────────

/**
 * Bounds the operations the executor accepts, before anything resolves:
 * `maxDepth` levels of nested fields (a root field is level 1; inline
 * fragments add no level) and `maxFields` field selections in all,
 * counted in the document, not multiplied by list sizes. An operation
 * over either limit fails validation, so a client cannot make the server
 * walk an unbounded tree.
 *
 * Preconditions: both limits are at least 1; InvalidSettingException
 * otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $order = new ObjectType('Order', [new FieldDefinition('id', 'ID')]);
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('order', $order)]));
 * $executor = new Executor($schema, new ExecutionLimits(maxDepth: 1));
 *
 * $query = new Operation(OperationType::Query, [new Field('order', selectionSet: [new Field('id')])]);
 * $result = $executor->execute($query);
 *
 * assert($result->errors[0]->message === 'The operation nests fields more than 1 levels deep.');
 * ```
 *
 * References: OWASP ASVS 5.0 V4.3.1 (GraphQL depth and amount
 * limiting); ADR-007.
 *
 * @api
 */
final readonly class ExecutionLimits
{
    public function __construct(
        public int $maxDepth = 15,
        public int $maxFields = 1000,
    ) {
        if ($maxDepth < 1) {
            throw InvalidSettingException::maxDepthBelowOne($maxDepth);
        }

        if ($maxFields < 1) {
            throw InvalidSettingException::maxFieldsBelowOne($maxFields);
        }
    }
}
