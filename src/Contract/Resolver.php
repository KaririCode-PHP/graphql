<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use KaririCode\GraphQL\Execution\ExecutionContext;
use KaririCode\GraphQL\Execution\ResolveInfo;

/**
 * Field resolver contract (GraphQL spec §6.4).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): resolvers are composable
 * stages in the execution pipeline — parent → resolver → child.
 *
 * Spec V4.0 §1.3: interface without "Interface" suffix.
 *
 * Resolvers receive four arguments following the GraphQL convention:
 * root value, field arguments, execution context, and resolve info.
 *
 * @see https://spec.graphql.org/October2021/#sec-Value-Resolution
 */
interface Resolver
{
    /**
     * Resolve a field value.
     *
     * @param mixed                $rootValue Parent object or array
     * @param array<string, mixed> $args      Field arguments
     * @param ExecutionContext      $context   Per-request context
     * @param ResolveInfo          $info      Field metadata
     * @return mixed
     */
    public function resolve(
        mixed $rootValue,
        array $args,
        ExecutionContext $context,
        ResolveInfo $info,
    ): mixed;
}
