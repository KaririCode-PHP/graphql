<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;

// ── Validation: OperationValidator ───────────────────────────────────
// Whether an operation may run against the schema, and why not.
// ─────────────────────────────────────────────────────────────────────

/**
 * Validates an operation before execution: the limits first (depth and
 * size), then the operation type (subscriptions are not executed), the
 * variable definitions, the selection sets and the variable usages. It
 * returns the errors found, each with code GRAPHQL_VALIDATION_FAILED, the
 * first hundred and one entry that says there are more (ADR-012); an empty
 * list means the operation may run.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; each call keeps its findings apart.
 *
 * Side effects: none, if the custom scalars' parsers have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Validation\OperationValidator;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $validator = new OperationValidator($schema, new ExecutionLimits());
 *
 * $errors = $validator->validate(new Operation(OperationType::Query, [new Field('totl')]));
 *
 * assert($errors[0]->message === 'Cannot query field "totl" on type "Query".');
 * assert($validator->validate(new Operation(OperationType::Query, [new Field('total')])) === []);
 * ```
 *
 * References: GraphQL October 2021 §5 (validation) and §6.1 (a request
 * is validated before it runs); ADR-007, ADR-012.
 *
 * @api
 */
final readonly class OperationValidator
{
    public function __construct(
        private Schema $schema,
        private ExecutionLimits $limits,
    ) {}

    /** @return list<GraphQLError> */
    public function validate(Operation $operation): array
    {
        $limits = (new LimitChecker($this->limits))->check($operation);

        if ($limits !== []) {
            return $limits;
        }

        if ($operation->type === OperationType::Subscription) {
            return [GraphQLError::validation('Subscriptions are not supported; this executor runs queries and mutations.')];
        }

        $root = $this->schema->rootType($operation->type);

        if ($root === null) {
            return [GraphQLError::validation("The schema defines no {$operation->type->keyword()} type.")];
        }

        $context = new Context();
        $variables = new VariableValidator($this->schema, $context);
        $variables->definitions($operation->variables);
        (new SelectionValidator($this->schema, $context))->selections($root, $operation->selectionSet);
        $variables->usages($operation->variables);

        return $context->errors();
    }
}
