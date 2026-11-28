<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

/**
 * GraphQL non-null type wrapper (GraphQL spec §3.11).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Wraps any type to guarantee a non-null value. A non-null field
 * that resolves to null triggers a field error propagated upward
 * to the nearest nullable parent (GraphQL spec §6.4.4).
 *
 * SDL notation: Type!
 *
 * @see https://spec.graphql.org/October2021/#sec-Wrapping-Types
 */
final readonly class NonNullType
{
    public function __construct(
        public object|string $ofType,
    ) {
    }
}
