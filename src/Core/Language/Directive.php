<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;

// ── Language: Directive ──────────────────────────────────────────────
// A directive on a field or inline fragment, such as @skip(if: $x).
// ─────────────────────────────────────────────────────────────────────

/**
 * Annotates a selection. The executor knows @skip and @include, each
 * with a required Boolean "if"; validation rejects any other directive,
 * because ignoring one could change what a client meant (ADR-007).
 *
 * Preconditions: the name and the argument names follow the GraphQL name
 * syntax; InvalidOperationException otherwise.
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
 * use KaririCode\GraphQL\Core\Language\Directive;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Language\Variable;
 * use KaririCode\GraphQL\Core\Language\VariableDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $schema = new Schema(new ObjectType('Query', [new FieldDefinition('email', 'String')]));
 * $include = new Directive('include', ['if' => new Variable('withEmail')]);
 * $email = new Field('email', directives: [$include]);
 * $query = new Operation(OperationType::Query, [$email], variables: [
 *     new VariableDefinition('withEmail', new NonNullType('Boolean')),
 * ]);
 *
 * $customer = ['email' => 'ana@example.com'];
 * $result = (new Executor($schema))->execute($query, ['withEmail' => false], $customer);
 *
 * assert($result->data === []);
 * ```
 *
 * References: GraphQL October 2021 §2.12 (directives) and §3.13.1–§3.13.2
 * (@skip, @include).
 *
 * @api
 */
final readonly class Directive
{
    /** @param array<string, mixed> $arguments */
    public function __construct(
        public string $name,
        public array $arguments = [],
    ) {
        Name::check(DocumentElement::Directive, $name);

        foreach (array_keys($arguments) as $argument) {
            Name::check(DocumentElement::Argument, $argument);
        }
    }
}
