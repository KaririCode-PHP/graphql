<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Exception\ConfigurationException;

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
 * Preconditions: both limits are at least 1; ConfigurationException
 * otherwise.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $executor = new Executor($schema, new ExecutionLimits(maxDepth: 8, maxFields: 300));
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
            throw ConfigurationException::invalidSetting('ExecutionLimits', 'maxDepth must be at least 1');
        }

        if ($maxFields < 1) {
            throw ConfigurationException::invalidSetting('ExecutionLimits', 'maxFields must be at least 1');
        }
    }
}
