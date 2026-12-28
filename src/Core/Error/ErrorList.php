<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Error;

// ── Error: ErrorList ─────────────────────────────────────────────────
// The errors of one response, the first hundred of them.
// ─────────────────────────────────────────────────────────────────────

/**
 * Collects the errors of one response in the order they happen. After the
 * first hundred it adds one last entry, which says that more were left out
 * and carries the code of the first of those, and keeps no other: a client
 * can repeat one mistake in many fields and items.
 *
 * @internal
 *
 * Preconditions: one list per response.
 *
 * Thread-safety: mutable; belongs to one validation, coercion or execution.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $errors->add(GraphQLError::badInput('Variable "$id" of required type "ID!" was not provided.'));
 *
 * References: GraphQL October 2021 §7.1.2 (errors); ADR-012.
 */
final class ErrorList
{
    private const int MAX_ERRORS = 100;

    /** @var list<GraphQLError> */
    private array $errors = [];

    public function add(GraphQLError $error): void
    {
        $count = count($this->errors);

        if ($count < self::MAX_ERRORS) {
            $this->errors[] = $error;
        } elseif ($count === self::MAX_ERRORS) {
            $this->errors[] = new GraphQLError(
                message: 'There are more errors; only the first ' . self::MAX_ERRORS . ' are listed.',
                extensions: array_intersect_key($error->extensions, ['code' => true]),
            );
        }
    }

    /** True once an error was left out: another one would not be listed. */
    public function isClosed(): bool
    {
        return count($this->errors) > self::MAX_ERRORS;
    }

    /** @return list<GraphQLError> */
    public function all(): array
    {
        return $this->errors;
    }
}
