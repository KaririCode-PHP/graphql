<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use Closure;

// ── Contract: AbstractType ───────────────────────────────────────────
// An interface or union, resolved to an object type for each value.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets the executor find the object type of a value returned for an
 * interface or union field. resolveType, when given, receives the value,
 * the context and the ResolveInfo and returns an object type or its
 * name; without it the executor asks the possible types' isTypeOf, then
 * reads a "__typename" key or public property of the value.
 *
 * Preconditions: resolveType returns a type the schema lists as possible
 * for this abstract type, or the field fails.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: those of resolveType, which should have none.
 *
 * Example:
 *
 *     new UnionType('SearchResult', ['User', 'Post'], resolveType: static fn (mixed $value): string => $value instanceof User ? 'User' : 'Post');
 *
 * References: GraphQL October 2021 §3.7 (interfaces), §3.8 (unions) and
 * §6.4.3 (ResolveAbstractType); ADR-001.
 *
 * @api
 */
interface AbstractType extends CompositeType
{
    public ?Closure $resolveType { get; }
}
