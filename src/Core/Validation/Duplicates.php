<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Validation;

// ── Validation: Duplicates ───────────────────────────────────────────
// The names that occur more than once in a list.
// ─────────────────────────────────────────────────────────────────────

/**
 * Finds repeated names (arguments of a field, members of a union,
 * interfaces of a type, variables of an operation, directives of a
 * selection), each reported once, in the order of their first
 * occurrence.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Validation\Duplicates;
 *
 * assert(Duplicates::of(['id', 'name', 'id', 'id']) === ['id']);
 * ```
 *
 * References: GraphQL October 2021 §3.6 (unique names), §5.7.3 (directives
 * are unique per location) and §5.8.1 (variable uniqueness).
 *
 * @api
 */
final class Duplicates
{
    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    public static function of(array $names): array
    {
        $repeated = [];

        foreach (array_count_values($names) as $name => $count) {
            if ($count > 1) {
                $repeated[] = $name;
            }
        }

        return $repeated;
    }
}
