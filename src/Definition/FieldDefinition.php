<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Definition;

/**
 * Immutable field definition within an object or interface type.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Each field in a GraphQL object has a return type, optional
 * arguments, an optional resolver, and introspection metadata
 * (description, deprecation reason).
 *
 * @see https://spec.graphql.org/October2021/#FieldDefinition
 */
final readonly class FieldDefinition
{
    /**
     * @param string                  $name              Field name
     * @param object|string           $type              Return type (named or wrapper)
     * @param array<string, Argument> $arguments         Field arguments
     * @param callable|null           $resolver          Field resolver (null = default)
     * @param string                  $description       Introspection description
     * @param string|null             $deprecationReason Null if not deprecated
     */
    public function __construct(
        public string $name,
        public object|string $type,
        public array $arguments = [],
        public mixed $resolver = null,
        public string $description = '',
        public ?string $deprecationReason = null,
    ) {
    }

    public function isDeprecated(): bool
    {
        return $this->deprecationReason !== null;
    }

    public function hasResolver(): bool
    {
        return $this->resolver !== null;
    }

    public function hasArguments(): bool
    {
        return $this->arguments !== [];
    }
}
