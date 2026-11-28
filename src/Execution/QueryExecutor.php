<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Execution;

use KaririCode\GraphQL\Contract\Schema;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Error\GraphQLError;
use KaririCode\GraphQL\Exception\ExecutionException;
use KaririCode\GraphQL\Type\ObjectType;

/**
 * GraphQL query execution engine (GraphQL spec §6).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): executes the
 * resolve → collect → coerce pipeline depth-first per field.
 *
 * Spec V4.0: final class.
 *
 * Accepts a pre-parsed operation (field selections as arrays)
 * and executes them against the schema. Parsing is delegated to
 * KaririCode\Parser or any external GraphQL parser — this engine
 * is parser-agnostic (ARFA P4).
 *
 * @see https://spec.graphql.org/October2021/#sec-Executing-Requests
 */
final class QueryExecutor
{
    private readonly FieldResolver $fieldResolver;

    public function __construct(
        private readonly Schema $schema,
        ?FieldResolver $fieldResolver = null,
        private readonly int $maxDepth = 15,
    ) {
        $this->fieldResolver = $fieldResolver ?? new FieldResolver();
    }

    /**
     * Execute a pre-parsed operation.
     *
     * @param OperationType             $operation  Operation type
     * @param array<string, mixed>      $selections Field selections (parsed AST)
     * @param array<string, mixed>      $variables  Operation variables
     * @param mixed                     $rootValue  Root value
     * @param array<string, mixed>      $context    Application context
     */
    public function execute(
        OperationType $operation,
        array $selections,
        array $variables = [],
        mixed $rootValue = null,
        array $context = [],
    ): ExecutionResult {
        $rootType = $this->schema->rootTypeFor($operation);

        if ($rootType === null) {
            return ExecutionResult::error(
                GraphQLError::create("Schema does not support {$operation->sdlKeyword()} operations"),
            );
        }

        $executionContext = new ExecutionContext(
            $this->schema,
            $variables,
            $rootValue,
            $context,
        );

        $errors = [];

        try {
            $data = $this->resolveFields(
                $rootType,
                $rootValue,
                $selections,
                $executionContext,
                [],
                $errors,
                0,
            );
        } catch (ExecutionException $e) {
            return ExecutionResult::error(
                GraphQLError::fromException($e),
            );
        }

        return $errors === []
            ? ExecutionResult::success($data)
            : ExecutionResult::partial($data, $errors);
    }

    /**
     * @param list<GraphQLError> $errors Collected errors (mutated)
     * @return array<string, mixed>
     */
    private function resolveFields(
        ObjectType $objectType,
        mixed $rootValue,
        array $selections,
        ExecutionContext $context,
        array $path,
        array &$errors,
        int $depth,
    ): array {
        if ($depth > $this->maxDepth) {
            throw ExecutionException::maxDepthExceeded($this->maxDepth);
        }

        $result = [];

        foreach ($selections as $fieldName => $subSelections) {
            $fieldPath = [...$path, $fieldName];
            $fieldDef = $objectType->field($fieldName);

            if ($fieldDef === null) {
                $errors[] = GraphQLError::fieldNotFound($fieldName, $objectType->name, $fieldPath);
                continue;
            }

            try {
                $resolvedValue = $this->fieldResolver->resolveField(
                    $rootValue,
                    $fieldDef,
                    is_array($subSelections) ? ($subSelections['__args'] ?? []) : [],
                    $context,
                    new ResolveInfo(
                        $fieldName,
                        $fieldDef->type,
                        $objectType->name,
                        $fieldPath,
                    ),
                );

                // Nested selection: resolve child fields
                if (is_array($subSelections) && !isset($subSelections['__args'])) {
                    $childType = $this->resolveNamedType($fieldDef->type);

                    if ($childType instanceof ObjectType && $resolvedValue !== null) {
                        $resolvedValue = $this->resolveFields(
                            $childType,
                            $resolvedValue,
                            $subSelections,
                            $context,
                            $fieldPath,
                            $errors,
                            $depth + 1,
                        );
                    }
                }

                $result[$fieldName] = $resolvedValue;
            } catch (\Throwable $e) {
                $errors[] = GraphQLError::fromException($e, $fieldPath);
                $result[$fieldName] = null;
            }
        }

        return $result;
    }

    private function resolveNamedType(object|string $type): ?object
    {
        if (is_string($type)) {
            return $this->schema->type($type);
        }

        // Unwrap NonNull/List wrappers — ofType is a public readonly property
        if (property_exists($type, 'ofType')) {
            return $this->resolveNamedType($type->ofType);
        }

        return $type;
    }
}
