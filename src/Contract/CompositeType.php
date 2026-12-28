<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

// ── Contract: CompositeType ──────────────────────────────────────────
// An object, interface or union: a type that takes a selection set.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks the types a selection set selects from: objects, interfaces and
 * unions. A field of a composite type must have a selection set, and an
 * inline fragment may only condition on one.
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
 * use KaririCode\GraphQL\Contract\CompositeType;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $order = new ObjectType('Order', [new FieldDefinition('id', 'ID')]);
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('order', $order)]));
 *
 * // an object is composite, so selecting it without { ... } is refused
 * $query = new Operation(OperationType::Query, [new Field('order')]);
 * $result = (new Executor($schema))->execute($query);
 *
 * assert($order instanceof CompositeType);
 * assert($result->hasErrors() && !$result->executed);
 * ```
 *
 * References: GraphQL October 2021 §5.3.3 (leaf field selections) and
 * §5.5.1.3 (fragments on composite types).
 *
 * @api
 */
interface CompositeType extends NamedType, OutputType {}
