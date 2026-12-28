<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Enum\OperationType;
use KaririCode\GraphQL\Exception\EmptySelectionSetException;

// ── Language: Operation ──────────────────────────────────────────────
// What the executor runs: a typed operation, built by a parser.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds one operation of a GraphQL document as values: its kind, its
 * root selection set, its variable definitions and an optional name. A
 * parser builds it from the text of a request (choosing the operation
 * the request names, and expanding fragment spreads into inline
 * fragments); the executor never sees text (ADR-001).
 *
 * Preconditions: the selection set is not empty and the name, if any,
 * follows the GraphQL name syntax; InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value; one operation may be executed any
 * number of times, with different variables.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Language\Variable;
 * use KaririCode\GraphQL\Core\Language\VariableDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * // query OrderTotal($id: ID!) { order(id: $id) }
 * $query = new Operation(
 *     OperationType::Query,
 *     [new Field('order', arguments: ['id' => new Variable('id')])],
 *     name: 'OrderTotal',
 *     variables: [new VariableDefinition('id', new NonNullType('ID'))],
 * );
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('order', 'Int', [new Argument('id', new NonNullType('ID'))],
 *         static fn (mixed $root, array $args): int => ['42' => 1990][$args['id']]),
 * ]));
 *
 * assert((new Executor($schema))->execute($query, ['id' => '42'])->data === ['order' => 1990]);
 * ```
 *
 * References: GraphQL October 2021 §2.3 (operations) and §6.1
 * (executing requests).
 *
 * @api
 */
final readonly class Operation
{
    /**
     * @param list<Selection> $selectionSet
     * @param list<VariableDefinition> $variables
     */
    public function __construct(
        public OperationType $type,
        public array $selectionSet,
        public ?string $name = null,
        public array $variables = [],
    ) {
        if ($selectionSet === []) {
            throw EmptySelectionSetException::ofOperation();
        }

        if ($name !== null) {
            Name::check(DocumentElement::Operation, $name);
        }
    }
}
