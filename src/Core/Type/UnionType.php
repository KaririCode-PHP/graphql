<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use Closure;
use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Contract\NamedType;

// ── Type: UnionType ──────────────────────────────────────────────────
// An abstract type: one of several object types.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lists the object types (as types or names) a field of this type may
 * return. Only `__typename` can be selected on the union itself; inline
 * fragments select the fields of each member. resolveType, or the
 * members' isTypeOf, tells which member a value is.
 *
 * Preconditions: at least one member, each an object type, none
 * repeated; the schema checks it when it is built.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none, if resolveType has none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Type\UnionType;
 *
 * $result = new UnionType('SearchResult', ['User', 'Post']);
 *
 * assert($result->memberNames() === ['User', 'Post']);
 * assert($result->includes('Post') && !$result->includes('Comment'));
 * ```
 *
 * References: GraphQL October 2021 §3.8 (unions).
 *
 * @api
 */
final readonly class UnionType implements AbstractType
{
    /** @param list<ObjectType|string> $types */
    public function __construct(
        public string $name,
        public array $types,
        public ?Closure $resolveType = null,
        public string $description = '',
    ) {}

    /** @return list<string> */
    public function memberNames(): array
    {
        return array_map(static fn(NamedType|string $type): string => is_string($type) ? $type : $type->name, $this->types);
    }

    public function includes(string $typeName): bool
    {
        return in_array(needle: $typeName, haystack: $this->memberNames(), strict: true);
    }
}
