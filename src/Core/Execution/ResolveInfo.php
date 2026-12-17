<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ObjectType;

// ── Execution: ResolveInfo ───────────────────────────────────────────
// What a resolver may know about the field it resolves.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes the field being resolved: its name, every selection of it
 * merged under one response key (`fields`, for looking ahead at the
 * sub-selection), its return type, the parent object type, the response
 * path, and the schema, operation, coerced variables and root value of
 * the request.
 *
 * Preconditions: built by the executor.
 *
 * Thread-safety: immutable value, one per field resolution.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     static fn (mixed $source, array $args, mixed $context, ResolveInfo $info): string => implode('.', $info->path);
 *
 * References: GraphQL October 2021 §6.4.2 (ResolveFieldValue).
 *
 * @api
 */
final readonly class ResolveInfo
{
    /**
     * @param non-empty-list<Field> $fields
     * @param list<string|int> $path
     * @param array<string, mixed> $variables
     */
    public function __construct(
        public string $fieldName,
        public array $fields,
        public Type $returnType,
        public ObjectType $parentType,
        public array $path,
        public Schema $schema,
        public Operation $operation,
        public array $variables,
        public mixed $rootValue,
    ) {}
}
