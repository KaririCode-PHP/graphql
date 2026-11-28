<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Execution;

use KaririCode\GraphQL\Contract\Schema;
use KaririCode\GraphQL\DataLoader\DataLoader;

/**
 * Per-request execution context (GraphQL spec §6.1).
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly class.
 * with* methods return new instances.
 *
 * Spec V4.0: final readonly class.
 *
 * Carries schema, variables, root value, and any application-level
 * context (authentication, data loaders) through the resolver tree.
 *
 * @see https://spec.graphql.org/October2021/#sec-Executing-Requests
 */
final readonly class ExecutionContext
{
    /**
     * @param Schema               $schema    The schema being executed against
     * @param array<string, mixed> $variables Operation variables
     * @param mixed                $rootValue Root value for resolvers
     * @param array<string, mixed> $context   Application context (auth, loaders)
     */
    public function __construct(
        public Schema $schema,
        public array $variables = [],
        public mixed $rootValue = null,
        public array $context = [],
    ) {
    }

    /**
     * Retrieve a named DataLoader from context.
     */
    public function loader(string $name): ?DataLoader
    {
        $loader = $this->context[$name] ?? null;

        return $loader instanceof DataLoader ? $loader : null;
    }

    public function withVariables(array $variables): self
    {
        return new self($this->schema, $variables, $this->rootValue, $this->context);
    }

    public function withRootValue(mixed $rootValue): self
    {
        return new self($this->schema, $this->variables, $rootValue, $this->context);
    }

    public function withContext(array $context): self
    {
        return new self($this->schema, $this->variables, $this->rootValue, $context);
    }
}
