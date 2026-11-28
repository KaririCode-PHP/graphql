<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Schema;

use KaririCode\GraphQL\Contract\TypeRegistry;
use KaririCode\GraphQL\Enum\ScalarTypeName;

/**
 * In-memory type registry with built-in scalar auto-registration.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): consulted during
 * execution to resolve named type references.
 *
 * Spec V4.0: final class.
 *
 * @see https://spec.graphql.org/October2021/#sec-Types
 */
final class InMemoryTypeRegistry implements TypeRegistry
{
    /** @var array<string, object> */
    private array $types = [];

    public function __construct()
    {
        $this->registerBuiltInScalars();
    }

    public function get(string $name): ?object
    {
        return $this->types[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    public function register(string $name, object $type): void
    {
        $this->types[$name] = $type;
    }

    public function all(): array
    {
        return $this->types;
    }

    private function registerBuiltInScalars(): void
    {
        foreach (ScalarTypeName::cases() as $scalar) {
            $this->types[$scalar->typeName()] = $scalar;
        }
    }
}
