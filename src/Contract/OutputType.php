<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: OutputType ─────────────────────────────────────────────
// A type a field may return.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks the types a field may return: scalars, enums, objects,
 * interfaces, unions and the wrappers. A wrapper is an output type only
 * when what it wraps is one; the schema checks that when it is built.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\OutputType;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Type\ListType;
 * use KaririCode\GraphQL\Core\Type\Notation;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 *
 * $item = new ObjectType('Item', [new FieldDefinition('sku', 'ID')]);
 * $items = new FieldDefinition('items', new ListType($item));
 *
 * assert($item instanceof OutputType);
 * assert($items->type instanceof OutputType && Notation::of($items->type) === '[Item]');
 * ```
 *
 * References: GraphQL October 2021 §3.4.2 (input and output types).
 *
 * @api
 */
interface OutputType extends Type {}
