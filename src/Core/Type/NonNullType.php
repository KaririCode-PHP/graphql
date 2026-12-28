<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Exception\NestedNonNullException;

// ── Type: NonNullType ────────────────────────────────────────────────
// A wrapper: the wrapped type without null.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a type (or the name of one) so null is not a valid value. A
 * field of a non-null type that resolves to null, or fails, makes its
 * parent null in turn, up to the nearest nullable field; an input of a
 * non-null type must be present and not null.
 *
 * Preconditions: the wrapped type is not itself non-null
 * (NestedNonNullException otherwise).
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('id', new NonNullType('ID'))]));
 * $query = new Operation(OperationType::Query, [new Field('id')]);
 *
 * $result = (new Executor($schema))->execute($query, rootValue: ['id' => null]);
 *
 * assert($result->data === null);   // the null climbs to the nearest nullable parent
 * assert($result->hasErrors());
 * ```
 *
 * References: GraphQL October 2021 §3.11 (non-null) and §6.4.4 (handling
 * field errors).
 *
 * @api
 */
final readonly class NonNullType implements InputType, OutputType
{
    public function __construct(
        public Type|string $ofType,
    ) {
        if ($ofType instanceof self) {
            throw NestedNonNullException::wrapped();
        }
    }
}
