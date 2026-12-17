<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Core\Error\GraphQLError;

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
 *     $result = $executor->execute($operation, variables: ['id' => '42']);
 *     echo json_encode($result->toResponse(), JSON_THROW_ON_ERROR);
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

    /** @return array{errors?: list<array<string, mixed>>, data?: array<string, mixed>|null} */
    public function toResponse(): array
    {
        $response = [];

        if ($this->errors !== []) {
            $response['errors'] = array_map(static fn(GraphQLError $error): array => $error->toResponse(), $this->errors);
        }

        if ($this->executed) {
            $response['data'] = $this->data;
        }

        return $response;
    }
}
