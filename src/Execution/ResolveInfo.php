<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Execution;

use KaririCode\GraphQL\Enum\OperationType;

/**
 * Field resolution metadata passed to every resolver (GraphQL spec §6.4).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Contains the field name, return type, parent type, the path from
 * root to the current field, and the operation type. Resolvers use
 * this metadata for logging, authorization, and data loader keying.
 *
 * @see https://spec.graphql.org/October2021/#sec-Value-Resolution
 */
final readonly class ResolveInfo
{
    /**
     * @param string        $fieldName     Field being resolved
     * @param object|string $returnType    Expected return type
     * @param string        $parentType    Parent object type name
     * @param list<string|int> $path       Path from root to this field
     * @param OperationType $operation     Current operation type
     */
    public function __construct(
        public string $fieldName,
        public object|string $returnType,
        public string $parentType,
        public array $path = [],
        public OperationType $operation = OperationType::Query,
    ) {
    }

    /**
     * Dot-notation path string (e.g. "user.posts.0.title").
     */
    public function pathString(): string
    {
        return implode('.', $this->path);
    }

    public function depth(): int
    {
        return count($this->path);
    }
}
