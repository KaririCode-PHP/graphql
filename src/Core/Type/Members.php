<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Enum\SchemaElement;
use KaririCode\GraphQL\Exception\DuplicateMemberException;

// ── Type: Members ────────────────────────────────────────────────────
// Indexes the fields of a type by name, rejecting repeated names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the name index of the fields of an object, interface or input
 * object type, so the executor finds a field in constant time and a type
 * with two fields of one name fails where it is built.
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
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Type\Members;
 *
 * $fields = [new FieldDefinition('id', 'ID'), new FieldDefinition('total', 'Int')];
 * $index = Members::index($fields, 'Order');
 *
 * assert(array_keys($index) === ['id', 'total']);
 * ```
 *
 * References: GraphQL October 2021 §3.6 (field names are unique).
 *
 * @api
 */
final class Members
{
    /**
     * @template T of FieldDefinition|Argument
     *
     * @param list<T> $members
     *
     * @return array<string, T>
     */
    public static function index(array $members, string $owner): array
    {
        $index = [];

        foreach ($members as $member) {
            if (array_key_exists($member->name, $index)) {
                throw DuplicateMemberException::of(element: $member instanceof FieldDefinition ? SchemaElement::Field : SchemaElement::InputField, owner: $owner, name: $member->name);
            }

            $index[$member->name] = $member;
        }

        return $index;
    }
}
