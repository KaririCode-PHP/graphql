<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Type;

/**
 * GraphQL list type wrapper (GraphQL spec §3.11).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 *
 * Spec V4.0: final readonly class.
 *
 * Wraps any type to indicate a list of that type.
 * SDL notation: [Type]
 *
 * @see https://spec.graphql.org/October2021/#sec-Wrapping-Types
 */
final readonly class ListType
{
    public function __construct(
        public object|string $ofType,
    ) {
    }
}
