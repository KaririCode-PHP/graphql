<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use Closure;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Validation\OperationValidator;

// ── Execution: Executor ──────────────────────────────────────────────
// Validates an operation, coerces its variables and executes it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs operations against one schema. execute() validates the operation
 * (limits first, then the rules of §5 the executor depends on), coerces
 * the variables, executes and returns an ExecutionResult; it does not
 * throw. A request that fails validation or variable coercion has errors
 * and no data; an executed one has data, with null and an error where a
 * field failed. Resolver exceptions reach the client only if ClientSafe;
 * every field error, whatever its kind, reaches `onError` with its path,
 * for logging.
 *
 * Preconditions: none; the schema is valid once built.
 *
 * Thread-safety: immutable; one executor serves any number of requests,
 * each execution keeping its state apart.
 *
 * Side effects: calls the resolvers and `onError`.
 *
 * Example:
 *
 *     $executor = new Executor($schema, onError: static fn (\Throwable $e, array $path) => $logger->error($e->getMessage(), ['path' => $path]));
 *     $result = $executor->execute($operation, variables: ['id' => '42'], context: $loaders);
 *
 * References: GraphQL October 2021 §6.1 (executing requests); ADR-005;
 * ADR-007.
 *
 * @api
 */
final readonly class Executor
{
    /** @param (Closure(\Throwable, list<string|int>): void)|null $onError */
    public function __construct(
        private Schema $schema,
        private ExecutionLimits $limits = new ExecutionLimits(),
        private ?Closure $onError = null,
    ) {}

    /** @param array<string, mixed> $variables the values the request provided, as decoded from JSON */
    public function execute(Operation $operation, array $variables = [], mixed $rootValue = null, mixed $context = null): ExecutionResult
    {
        $errors = (new OperationValidator($this->schema, $this->limits))->validate($operation);

        if ($errors !== []) {
            return ExecutionResult::rejected($errors);
        }

        $coerced = (new ValueCoercer($this->schema))->variables($operation->variables, $variables);

        if ($coerced->errors !== []) {
            return ExecutionResult::rejected($coerced->errors);
        }

        $root = $this->schema->rootType($operation->type);

        if ($root === null) {
            return ExecutionResult::rejected([GraphQLError::validation("The schema defines no {$operation->type->keyword()} type.")]);
        }

        $scope = new Scope(
            schema: $this->schema,
            operation: $operation,
            variables: $coerced->values,
            rootValue: $rootValue,
            context: $context,
            onError: $this->onError,
        );

        return (new Run($scope))->execute($root);
    }
}
