<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use Closure;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;

// ── Execution: Scope ─────────────────────────────────────────────────
// The inputs of one execution, fixed once it starts.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries what every step of one execution reads: the schema, the
 * operation, the coerced variables, the root value, the application
 * context and the error callback.
 *
 * @internal
 *
 * Preconditions: the operation passed validation and the variables were
 * coerced.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new Scope(schema: $schema, operation: $operation, variables: [], rootValue: null, context: null, onError: null);
 *
 * References: GraphQL October 2021 §6.1 (executing requests).
 */
final readonly class Scope
{
    /**
     * @param array<string, mixed> $variables
     * @param (Closure(\Throwable, list<string|int>): void)|null $onError
     */
    public function __construct(
        public Schema $schema,
        public Operation $operation,
        public array $variables,
        public mixed $rootValue,
        public mixed $context,
        public ?Closure $onError,
    ) {}
}
