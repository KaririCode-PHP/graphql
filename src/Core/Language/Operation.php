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
 *     // query UserName($id: ID!) { user(id: $id) { name } }
 *     $operation = new Operation(
 *         OperationType::Query,
 *         [new Field('user', arguments: ['id' => new Variable('id')], selectionSet: [new Field('name')])],
 *         name: 'UserName',
 *         variables: [new VariableDefinition('id', new NonNullType('ID'))],
 *     );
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
