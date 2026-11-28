<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Execution;

use KaririCode\GraphQL\Definition\FieldDefinition;

/**
 * Default field resolution logic (GraphQL spec §6.4.1).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): the resolver is one
 * stage in the execution pipeline per field.
 *
 * Spec V4.0: final class.
 *
 * Resolution order:
 * 1. Explicit resolver callable on the FieldDefinition
 * 2. Property/key access on the root value (default resolver)
 *
 * @see https://spec.graphql.org/October2021/#sec-Value-Resolution
 */
final class FieldResolver
{
    /**
     * Resolve a single field value.
     */
    public function resolveField(
        mixed $rootValue,
        FieldDefinition $fieldDef,
        array $args,
        ExecutionContext $context,
        ResolveInfo $info,
    ): mixed {
        // Explicit resolver takes precedence
        if ($fieldDef->hasResolver()) {
            return ($fieldDef->resolver)($rootValue, $args, $context, $info);
        }

        // Default resolver: property or array key access
        return $this->defaultResolve($rootValue, $info->fieldName);
    }

    /**
     * Default field resolution (GraphQL spec §6.4.1).
     *
     * Attempts object property access first, then array key access.
     * Returns null if neither is available.
     */
    private function defaultResolve(mixed $rootValue, string $fieldName): mixed
    {
        if (is_object($rootValue)) {
            if (property_exists($rootValue, $fieldName)) {
                return $rootValue->{$fieldName};
            }

            // Try getter method
            $getter = 'get' . ucfirst($fieldName);
            if (method_exists($rootValue, $getter)) {
                return $rootValue->{$getter}();
            }
        }

        if (is_array($rootValue)) {
            return $rootValue[$fieldName] ?? null;
        }

        return null;
    }
}
