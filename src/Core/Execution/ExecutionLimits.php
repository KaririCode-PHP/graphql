<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Exception\InvalidSettingException;

// ── Execution: ExecutionLimits ───────────────────────────────────────
// How deep and how large an operation may be.
// ─────────────────────────────────────────────────────────────────────

/**
 * Bounds the operations the executor accepts, before anything resolves:
 * `maxDepth` levels of nested fields (a root field is level 1),
 * `maxFields` selections in all, fields and inline fragments, and
 * `maxValues` values in arguments, directives and variable defaults: a
 * list or an input object is one value, and so is each member of it. Both
 * counts follow the operation, not the size of the lists that resolvers
 * return, and count a part that several fields share once for each. An
 * inline fragment adds no field level, but one path may hold at most twice
 * `maxDepth` of them. An operation over a limit fails validation, so a
 * client cannot make the server walk an unbounded tree. LimitChecker names
 * the fixed limits on the nesting of values and variable types.
 *
 * Preconditions: each limit is at least 1; InvalidSettingException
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
 * limiting); ADR-007, ADR-011.
 *
 * @api
 */
final readonly class ExecutionLimits
{
    public function __construct(
        public int $maxDepth = 15,
        public int $maxFields = 1000,
        public int $maxValues = 100_000,
    ) {
        if ($maxDepth < 1) {
            throw InvalidSettingException::maxDepthBelowOne($maxDepth);
        }

        if ($maxFields < 1) {
            throw InvalidSettingException::maxFieldsBelowOne($maxFields);
        }

        if ($maxValues < 1) {
            throw InvalidSettingException::maxValuesBelowOne($maxValues);
        }
    }
}
