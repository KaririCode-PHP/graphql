<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Exception\InvalidInputValueException;

// ── Execution: FieldArguments ────────────────────────────────────────
// The arguments of each field, coerced once per execution.
// ─────────────────────────────────────────────────────────────────────

/**
 * Coerces the arguments of a field once for all the objects that hold it:
 * they depend on the document and on the variables, never on the object. A
 * failure is kept too, and thrown again for each object. Arguments for
 * which a scalar built an object or a resource are coerced again each
 * time, so that no resolver receives one that another resolver may have
 * changed (LiteralCoercer::$isReusable).
 *
 * @internal
 *
 * Preconditions: the fields and the definitions live as long as the
 * execution, since they are told apart by their object ids.
 *
 * Thread-safety: holds the state of one execution; never shared.
 *
 * Side effects: none, if the custom scalars' parsers have none.
 *
 * Example:
 *
 *     $arguments = (new FieldArguments($scope))->of($definition, $node);
 *
 * References: GraphQL October 2021 §6.4.1 (CoerceArgumentValues); OWASP
 * ASVS 5.0 V4.3.1; ADR-011.
 */
final class FieldArguments
{
    private readonly LiteralCoercer $literals;

    /** @var array<int, array<int, array<string, mixed>|InvalidInputValueException>> by definition, then by field */
    private array $known = [];

    public function __construct(
        private readonly Scope $scope,
    ) {
        $this->literals = new LiteralCoercer($scope->schema);
    }

    /** @return array<string, mixed> */
    public function of(FieldDefinition $definition, Field $node): array
    {
        if ($definition->arguments === []) {
            return [];
        }

        $arguments = $this->known[spl_object_id($definition)][spl_object_id($node)] ?? $this->coerce($definition, $node);

        return $arguments instanceof InvalidInputValueException ? throw $arguments : $arguments;
    }

    /** @return array<string, mixed>|InvalidInputValueException */
    private function coerce(FieldDefinition $definition, Field $node): array|InvalidInputValueException
    {
        try {
            $arguments = $this->literals->arguments(definitions: $definition->arguments, nodes: $node->arguments, variables: $this->scope->variables);
        } catch (InvalidInputValueException $failure) {
            return $this->known[spl_object_id($definition)][spl_object_id($node)] = $failure;
        }

        if ($this->literals->isReusable) {
            $this->known[spl_object_id($definition)][spl_object_id($node)] = $arguments;
        }

        return $arguments;
    }
}
