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
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Execution\ResolveInfo;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('where', 'String', resolver: static fn (
 *         mixed $source,
 *         array $args,
 *         mixed $context,
 *         ResolveInfo $info,
 *     ): string => "{$info->parentType->name}.{$info->fieldName} as {$info->path[0]}"),
 * ]));
 * $query = new Operation(OperationType::Query, [new Field('where', alias: 'here')]);
 *
 * assert((new Executor($schema))->execute($query)->data === ['here' => 'Query.where as here']);
 * ```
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
