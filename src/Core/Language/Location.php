<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Exception\InvalidLocationException;

// ── Language: Location ───────────────────────────────────────────────
// A line and column in the source document, both from 1.
// ─────────────────────────────────────────────────────────────────────

/**
 * Points at the source of a field, when the parser records it, so an
 * error about that field can carry "locations" in the response.
 *
 * Preconditions: line and column are at least 1;
 * InvalidOperationException otherwise.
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
 * use KaririCode\GraphQL\Core\Language\Location;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('total', 'Int')]));
 * $field = new Field('totl', location: new Location(line: 3, column: 5));
 * $query = new Operation(OperationType::Query, [$field]);
 *
 * $error = (new Executor($schema))->execute($query)->errors[0]->toResponse();
 *
 * assert($error['locations'] === [['line' => 3, 'column' => 5]]);
 * ```
 *
 * References: GraphQL October 2021 §7.1.2 (error result format,
 * locations).
 *
 * @api
 */
final readonly class Location
{
    public function __construct(
        public int $line,
        public int $column,
    ) {
        if ($line < 1 || $column < 1) {
            throw InvalidLocationException::belowOne(line: $line, column: $column);
        }
    }
}
