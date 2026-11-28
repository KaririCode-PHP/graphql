<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

/**
 * Type registry for named type lookup (GraphQL spec §3.1).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): the registry is
 * consulted during execution to resolve type references.
 *
 * Spec V4.0 §1.3: interface without "Interface" suffix.
 *
 * @see https://spec.graphql.org/October2021/#sec-Types
 */
interface TypeRegistry
{
    public function get(string $name): ?object;

    public function has(string $name): bool;

    public function register(string $name, object $type): void;

    /**
     * @return array<string, object>
     */
    public function all(): array;
}
