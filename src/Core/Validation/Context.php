<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Core\Error\ErrorList;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Language\Location;

// ── Validation: Context ──────────────────────────────────────────────
// What one validation found: errors, variable usages, bad definitions.
// ─────────────────────────────────────────────────────────────────────

/**
 * Accumulates the outcome of validating one operation: the errors, the
 * variable usages met while walking the selections, and the variables
 * whose definitions are already reported as invalid (their usages are
 * not compared again). It lists the first hundred errors, then one entry
 * that says more were left out (ADR-012).
 *
 * Preconditions: one context per validation.
 *
 * Thread-safety: mutable; belongs to one validation.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\Location;
 * use KaririCode\GraphQL\Core\Validation\Context;
 *
 * $context = new Context();
 * $context->error('Unknown directive "@cached".', new Location(line: 2, column: 4));
 * $context->invalidate('id');
 *
 * assert($context->errors()[0]->extensions === ['code' => 'GRAPHQL_VALIDATION_FAILED']);
 * assert($context->isInvalid('id'));
 * ```
 *
 * References: GraphQL October 2021 §5 (validation); ADR-012.
 *
 * @api
 */
final class Context
{
    private readonly ErrorList $errors;

    /** @var list<VariableUsage> */
    private array $usages = [];

    /** @var array<array-key, true> by variable name */
    private array $invalidVariables = [];

    public function __construct()
    {
        $this->errors = new ErrorList();
    }

    public function error(string $message, ?Location $location = null): void
    {
        if (!$this->errors->isClosed()) {
            $this->errors->add(GraphQLError::validation($message, $location));
        }
    }

    public function use(VariableUsage $usage): void
    {
        $this->usages[] = $usage;
    }

    public function invalidate(string $variable): void
    {
        $this->invalidVariables[$variable] = true;
    }

    public function isInvalid(string $variable): bool
    {
        return array_key_exists($variable, $this->invalidVariables);
    }

    /** @return list<GraphQLError> */
    public function errors(): array
    {
        return $this->errors->all();
    }

    /** @return list<VariableUsage> */
    public function usages(): array
    {
        return $this->usages;
    }
}
