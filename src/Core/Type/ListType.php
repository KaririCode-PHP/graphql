<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Contract\InputType;
use KaririCode\GraphQL\Contract\OutputType;
use KaririCode\GraphQL\Contract\Type;

// ── Type: ListType ───────────────────────────────────────────────────
// A wrapper: a list of the wrapped type.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a type (or the name of one) as a list. A list field's resolver
 * returns any iterable; each item is completed as the wrapped type with
 * its index in the path. An input value that is not a list is coerced as
 * a list of one item.
 *
 * Preconditions: none; whether the list is an input or output type
 * follows the wrapped type, which the schema checks.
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
 * use KaririCode\GraphQL\Core\Type\ListType;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\Notation;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $tags = new ListType(new NonNullType('String'));
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('tags', $tags)]));
 * $query = new Operation(OperationType::Query, [new Field('tags')]);
 *
 * $root = ['tags' => new ArrayIterator(['new'])];
 * $result = (new Executor($schema))->execute($query, rootValue: $root);
 *
 * assert(Notation::of($tags) === '[String!]');
 * assert($result->data === ['tags' => ['new']]);
 * ```
 *
 * References: GraphQL October 2021 §3.11 (list).
 *
 * @api
 */
final readonly class ListType implements InputType, OutputType
{
    public function __construct(
        public Type|string $ofType,
    ) {}
}
