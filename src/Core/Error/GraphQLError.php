<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Error;

use KaririCode\GraphQL\Core\Language\Location;

// ── Error: GraphQLError ──────────────────────────────────────────────
// One entry of the "errors" list of a response.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes an error the response reports: a message, the source
 * locations and the response path it concerns, and extensions. The
 * executor sets extensions.code: GRAPHQL_VALIDATION_FAILED for a request
 * validation rejects, BAD_USER_INPUT for variables and arguments that do
 * not coerce, INTERNAL_SERVER_ERROR for a failure the client cannot fix;
 * a ClientSafe exception supplies its own extensions, and an exception of
 * a kariricode/contract family the client can act on carries its category,
 * such as NOT_FOUND (ADR-008). validation() and badInput() cut each name in
 * their message at 64 characters and the message at 1024 (ADR-012).
 *
 * Preconditions: the message holds nothing internal; the executor masks
 * the exceptions of the server, not those a client can act on (ADR-005,
 * ADR-008).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Error\GraphQLError;
 *
 * $error = new GraphQLError('Order not found.', path: ['order'], extensions: ['code' => 'NOT_FOUND']);
 *
 * assert($error->toResponse() === [
 *     'message' => 'Order not found.',
 *     'path' => ['order'],
 *     'extensions' => ['code' => 'NOT_FOUND'],
 * ]);
 * ```
 *
 * References: GraphQL October 2021 §7.1.2 (errors).
 *
 * @api
 */
final readonly class GraphQLError
{
    public const string VALIDATION_FAILED = 'GRAPHQL_VALIDATION_FAILED';

    public const string BAD_USER_INPUT = 'BAD_USER_INPUT';

    public const string INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';

    /**
     * @param list<Location> $locations
     * @param list<string|int> $path
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public string $message,
        public array $locations = [],
        public array $path = [],
        public array $extensions = [],
    ) {}

    public static function validation(string $message, ?Location $location = null): self
    {
        return new self(message: ErrorText::message($message), locations: $location === null ? [] : [$location], extensions: ['code' => self::VALIDATION_FAILED]);
    }

    public static function badInput(string $message): self
    {
        return new self(message: ErrorText::message($message), extensions: ['code' => self::BAD_USER_INPUT]);
    }

    /** @return array{message: string, locations?: list<array{line: int, column: int}>, path?: list<string|int>, extensions?: array<string, mixed>} */
    public function toResponse(): array
    {
        $response = ['message' => $this->message];

        if ($this->locations !== []) {
            $response['locations'] = array_map(static fn(Location $location): array => ['line' => $location->line, 'column' => $location->column], $this->locations);
        }

        if ($this->path !== []) {
            $response['path'] = $this->path;
        }

        if ($this->extensions !== []) {
            $response['extensions'] = $this->extensions;
        }

        return $response;
    }
}
