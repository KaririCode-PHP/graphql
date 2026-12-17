<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use KaririCode\GraphQL\Core\Execution\ResolveInfo;

// ── Contract: Resolver ───────────────────────────────────────────────
// A field resolver written as a class, for injection.
// ─────────────────────────────────────────────────────────────────────

/**
 * Produces the value of one field, as a class a container can build with
 * its dependencies. A closure with the same parameters is the other way
 * to give a field its resolver. The result may be a value, a Deferred, or
 * a Throwable (treated as thrown).
 *
 * Preconditions: `$arguments` are the coerced arguments of the field,
 * keyed by name, with defaults applied.
 *
 * Thread-safety: an implementation is called for many fields and values
 * within one request; keep it stateless or scoped to the request.
 *
 * Side effects: the implementation's own; a mutation's resolver changes
 * state, a query's should not.
 *
 * Example:
 *
 *     final readonly class UserById implements Resolver
 *     {
 *         public function __construct(private Users $users) {}
 *
 *         public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed
 *         {
 *             return $this->users->find((string) $arguments['id']);
 *         }
 *     }
 *
 * References: GraphQL October 2021 §6.4.2 (value resolution).
 *
 * @api
 */
interface Resolver
{
    /** @param array<string, mixed> $arguments */
    public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed;
}
