<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Definition;

/**
 * Immutable argument definition for fields and directives.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Arguments provide parameterized inputs to fields and directives.
 * Each argument has a type and an optional default value.
 *
 * @see https://spec.graphql.org/October2021/#sec-Field-Arguments
 */
final readonly class Argument
{
    private const SENTINEL = '__NO_DEFAULT__';

    /**
     * @param string        $name        Argument name
     * @param object|string $type        Expected type
     * @param mixed         $defaultValue Default (SENTINEL = no default)
     * @param string        $description Introspection description
     */
    public function __construct(
        public string $name,
        public object|string $type,
        public mixed $defaultValue = self::SENTINEL,
        public string $description = '',
    ) {
    }

    public function hasDefaultValue(): bool
    {
        return $this->defaultValue !== self::SENTINEL;
    }

    public function isRequired(): bool
    {
        return !$this->hasDefaultValue();
    }
}
