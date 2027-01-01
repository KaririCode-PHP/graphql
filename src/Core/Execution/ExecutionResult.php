<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Core\Error\GraphQLError;
use stdClass;

// ── Execution: ExecutionResult ───────────────────────────────────────
// The response of one execution: data, errors, or both.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds what the response carries. A request that fails before execution
 * (validation, variables) has errors and no "data" entry; an executed
 * request has "data", possibly with null where fields failed, and the
 * field errors. toResponse() gives the map to encode as JSON, errors
 * first.
 *
 * Preconditions: built by the executor through rejected() or executed().
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $query = new Operation(OperationType::Query, [new Field('total')]);
 * $result = (new Executor($schema))->execute($query, rootValue: ['total' => 1990]);
 *
 * assert(!$result->hasErrors());
 * assert(json_encode($result->toResponse()) === '{"data":{"total":1990}}');
 * ```
 *
 * References: GraphQL October 2021 §7.1 (response format).
 *
 * @api
 */
final readonly class ExecutionResult
{
    /**
     * @param array<string, mixed>|null $data
     * @param list<GraphQLError> $errors
     */
    private function __construct(
        public ?array $data,
        public array $errors,
        public bool $executed,
    ) {}

    /** @param list<GraphQLError> $errors */
    public static function rejected(array $errors): self
    {
        return new self(data: null, errors: $errors, executed: false);
    }

    /**
     * @param array<string, mixed>|null $data
     * @param list<GraphQLError> $errors
     */
    public static function executed(?array $data, array $errors): self
    {
        return new self(data: $data, errors: $errors, executed: true);
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * The response for json_encode(): an object without fields, the data included, is a stdClass, so it is not written as [].
     *
     * @return array{errors?: list<array<string, mixed>>, data?: array<string, mixed>|stdClass|null}
     */
    public function toResponse(): array
    {
        $response = [];

        if ($this->errors !== []) {
            $response['errors'] = array_map(static fn(GraphQLError $error): array => $error->toResponse(), $this->errors);
        }

        if ($this->executed) {
            $response['data'] = $this->data === [] ? new stdClass() : $this->data;
        }

        return $response;
    }
}
