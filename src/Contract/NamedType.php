<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: NamedType ──────────────────────────────────────────────
// A type with a name of its own, kept once in the schema's type map.
// ─────────────────────────────────────────────────────────────────────

/**
 * Exposes the name and description of a named type. The schema keys its
 * type map by the name, and string references resolve through it.
 *
 * Preconditions: the name follows the GraphQL name syntax and does not
 * start with "__"; the schema checks it when it is built.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\NamedType;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $product = new ObjectType('Product', [new FieldDefinition('sku', 'ID')], description: 'An item.');
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('product', $product)]));
 *
 * $type = $schema->type('Product');
 * assert($type instanceof NamedType && $type->description === 'An item.');
 * ```
 *
 * References: GraphQL October 2021 §2.1.9 (names) and §3.
 *
 * @api
 */
interface NamedType extends Type
{
    public string $name { get; }

    public string $description { get; }
}
