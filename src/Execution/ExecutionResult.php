<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Execution;

use KaririCode\GraphQL\Error\GraphQLError;

/**
 * Immutable GraphQL execution result (GraphQL spec §7.1).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class
 * with static factories.
 *
 * Spec V4.0: final readonly class.
 *
 * A GraphQL response contains a "data" key (nullable) and an
 * optional "errors" key. Partial results are valid — errors in
 * one field do not prevent resolution of sibling fields.
 *
 * @see https://spec.graphql.org/October2021/#sec-Response-Format
 */
final readonly class ExecutionResult
{
    /**
     * @param array<string, mixed>|null $data   Resolved data (null on total failure)
     * @param list<GraphQLError>        $errors Execution errors
     * @param array<string, mixed>      $extensions Optional extensions
     */
    public function __construct(
        public ?array $data = null,
        public array $errors = [],
        public array $extensions = [],
    ) {
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function hasData(): bool
    {
        return $this->data !== null;
    }

    /**
     * Spec-compliant JSON-serializable array (GraphQL spec §7.1).
     *
     * @return array<string, mixed>
     */
    public function toResponse(): array
    {
        $response = [];

        if ($this->data !== null) {
            $response['data'] = $this->data;
        }

        if ($this->errors !== []) {
            $response['errors'] = array_map(
                static fn (GraphQLError $error): array => $error->toResponse(),
                $this->errors,
            );
        }

        if ($this->extensions !== []) {
            $response['extensions'] = $this->extensions;
        }

        return $response;
    }

    // ── Factories ────────────────────────────────────────────────────────

    public static function success(array $data, array $extensions = []): self
    {
        return new self($data, [], $extensions);
    }

    public static function partial(array $data, array $errors, array $extensions = []): self
    {
        return new self($data, $errors, $extensions);
    }

    public static function error(GraphQLError ...$errors): self
    {
        return new self(null, array_values($errors));
    }
}
