<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;

// ── Language: Variable ───────────────────────────────────────────────
// A reference to a variable inside an argument value: $name.
// ─────────────────────────────────────────────────────────────────────

/**
 * Stands for the value of an operation variable wherever an argument
 * value or a part of one goes. The operation must define the variable,
 * with a type its position accepts; validation checks both.
 *
 * Preconditions: the name follows the GraphQL name syntax, without "$";
 * InvalidOperationException otherwise.
 *
 * Thread-safety: immutable value.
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
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('sku', 'String', [new Argument('code', 'String')],
 *         static fn (mixed $root, array $args): string => $args['code']),
 * ]));
 * $query = new Operation(
 *     OperationType::Query,
 *     [new Field('sku', ['code' => new Variable('code')])],
 *     variables: [new VariableDefinition('code', 'String')],
 * );
 *
 * assert((new Executor($schema))->execute($query, ['code' => 'A-1'])->data === ['sku' => 'A-1']);
 * ```
 *
 * References: GraphQL October 2021 §2.10 (variables).
 *
 * @api
 */
final readonly class Variable
{
    public function __construct(
        public string $name,
    ) {
        Name::check(DocumentElement::Variable, $name);
    }
}
