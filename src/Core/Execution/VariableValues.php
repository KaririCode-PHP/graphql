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
 * and the errors, one per variable that failed, the first hundred of them
 * (ADR-012). Any error rejects the request before execution.
 *
 * Preconditions: built by ValueCoercer::variables().
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ValueCoercer;
 * use KaririCode\GraphQL\Core\Language\VariableDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $definitions = [
 *     new VariableDefinition('first', 'Int'),
 *     new VariableDefinition('id', new NonNullType('ID')),
 * ];
 *
 * $coerced = (new ValueCoercer($schema))->variables($definitions, ['first' => 5]);
 *
 * assert($coerced->values === ['first' => 5]);
 * assert(count($coerced->errors) === 1);   // $id was required
 * ```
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
