<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Core\Error\GraphQLError;

// ── Execution: VariableValues ────────────────────────────────────────
// The coerced variables of a request, or why they could not be.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the outcome of coercing the variables a request provided: the
 * coerced values by name (a variable left out without default is absent)
 * and the errors, one per variable that failed. Any error rejects the
 * request before execution.
 *
 * Preconditions: built by ValueCoercer::variables().
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $coerced = $coercer->variables($operation->variables, ['first' => 5]);
 *     $coerced->values; // ['first' => 5]
 *
 * References: GraphQL October 2021 §6.1.2 (CoerceVariableValues).
 *
 * @api
 */
final readonly class VariableValues
{
    /**
     * @param array<string, mixed> $values
     * @param list<GraphQLError> $errors
     */
    public function __construct(
        public array $values,
        public array $errors,
    ) {}
}
