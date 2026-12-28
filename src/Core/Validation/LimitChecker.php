<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\InlineFragment;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Language\Selection;

// ── Validation: LimitChecker ─────────────────────────────────────────
// Rejects an operation deeper or larger than the limits allow.
// ─────────────────────────────────────────────────────────────────────

/**
 * Measures the nesting depth and the number of field selections of an
 * operation and rejects it when either exceeds ExecutionLimits. It runs
 * before any other rule and stops descending once a limit is passed, so
 * the work it does is bounded by the limits, not by the operation.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Validation\LimitChecker;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $query = new Operation(OperationType::Query, [new Field('id'), new Field('total')]);
 *
 * $errors = (new LimitChecker(new ExecutionLimits(maxFields: 1)))->check($query);
 *
 * assert($errors[0]->message === 'The operation selects more than 1 fields.');
 * ```
 *
 * References: OWASP ASVS 5.0 V4.3.1; ADR-007.
 *
 * @api
 */
final readonly class LimitChecker
{
    public function __construct(
        private ExecutionLimits $limits,
    ) {}

    /** @return list<GraphQLError> */
    public function check(Operation $operation): array
    {
        [$depth, $fields] = $this->measure(selections: $operation->selectionSet, level: 1, fields: 0);
        $errors = [];

        if ($depth > $this->limits->maxDepth) {
            $errors[] = GraphQLError::validation("The operation nests fields more than {$this->limits->maxDepth} levels deep.");
        }

        if ($fields > $this->limits->maxFields) {
            $errors[] = GraphQLError::validation("The operation selects more than {$this->limits->maxFields} fields.");
        }

        return $errors;
    }

    /**
     * @param list<Selection> $selections
     *
     * @return array{int, int} the deepest level reached and the fields counted so far
     */
    private function measure(array $selections, int $level, int $fields): array
    {
        $depth = 0;

        foreach ($selections as $selection) {
            if ($level > $this->limits->maxDepth || $fields > $this->limits->maxFields) {
                return [max($depth, $level), $fields];
            }

            if ($selection instanceof Field) {
                [$reached, $fields] = $this->field(field: $selection, level: $level, fields: $fields + 1);
                $depth = max($depth, $reached);
            } elseif ($selection instanceof InlineFragment) {
                [$reached, $fields] = $this->measure(selections: $selection->selectionSet, level: $level, fields: $fields);
                $depth = max($depth, $reached);
            }
        }

        return [$depth, $fields];
    }

    /** @return array{int, int} */
    private function field(Field $field, int $level, int $fields): array
    {
        if ($field->selectionSet === null) {
            return [$level, $fields];
        }

        [$reached, $fields] = $this->measure(selections: $field->selectionSet, level: $level + 1, fields: $fields);

        return [max($level, $reached), $fields];
    }
}
