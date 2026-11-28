<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Error;

/**
 * GraphQL spec-compliant error (GraphQL spec §7.1.2).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class
 * with static factories.
 *
 * Spec V4.0: final readonly class.
 *
 * Every error in a GraphQL response has a message, optional
 * locations (line/column in the query), an optional path (field
 * path from root), and optional extensions for custom metadata.
 *
 * @see https://spec.graphql.org/October2021/#sec-Errors
 */
final readonly class GraphQLError
{
    /**
     * @param string                $message    Human-readable error message
     * @param list<array{line: int, column: int}> $locations Source locations
     * @param list<string|int>      $path       Field path from root
     * @param array<string, mixed>  $extensions Custom error metadata
     */
    public function __construct(
        public string $message,
        public array $locations = [],
        public array $path = [],
        public array $extensions = [],
    ) {
    }

    /**
     * Spec-compliant error response format (GraphQL spec §7.1.2).
     *
     * @return array<string, mixed>
     */
    public function toResponse(): array
    {
        $response = ['message' => $this->message];

        if ($this->locations !== []) {
            $response['locations'] = $this->locations;
        }

        if ($this->path !== []) {
            $response['path'] = $this->path;
        }

        if ($this->extensions !== []) {
            $response['extensions'] = $this->extensions;
        }

        return $response;
    }

    // ── Factories ────────────────────────────────────────────────────────

    public static function create(string $message, array $path = []): self
    {
        return new self($message, path: $path);
    }

    public static function fieldNotFound(string $field, string $type, array $path = []): self
    {
        return new self(
            "Field '{$field}' not found on type '{$type}'",
            path: $path,
            extensions: ['code' => 'FIELD_NOT_FOUND'],
        );
    }

    public static function validationError(string $message, array $locations = []): self
    {
        return new self(
            $message,
            $locations,
            extensions: ['code' => 'VALIDATION_ERROR'],
        );
    }

    public static function fromException(\Throwable $e, array $path = []): self
    {
        return new self(
            $e->getMessage(),
            path: $path,
            extensions: ['code' => 'INTERNAL_ERROR'],
        );
    }
}
