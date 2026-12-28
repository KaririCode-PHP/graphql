<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Exception\InvalidDocumentNameException;

// ── Language: EnumLiteral ────────────────────────────────────────────
// An enum value written in a document: ACTIVE, not "ACTIVE".
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps an enum literal apart from a string literal, as the grammar
 * does: an enum argument written in the document accepts only an enum
 * literal, and a string or other scalar accepts none. A variable of an
 * enum type carries a string instead, since JSON has no enum literals.
 *
 * Preconditions: the name follows the GraphQL name syntax and is not
 * true, false or null; InvalidOperationException otherwise.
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
 * use KaririCode\GraphQL\Core\Language\EnumLiteral;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\EnumType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $status = new EnumType('Status', ['ACTIVE', 'CLOSED']);
 * $schema = new Schema(new ObjectType('Query', [
 *     new FieldDefinition('accounts', 'String', [new Argument('status', $status)],
 *         static fn (mixed $root, array $args): string => $args['status']),
 * ]));
 * $executor = new Executor($schema);
 * $ask = static fn (mixed $value) => $executor->execute(
 *     new Operation(OperationType::Query, [new Field('accounts', ['status' => $value])]),
 * );
 *
 * assert($ask(new EnumLiteral('ACTIVE'))->data === ['accounts' => 'ACTIVE']);
 * assert($ask('ACTIVE')->hasErrors());   // a quoted string is not an enum literal
 * ```
 *
 * References: GraphQL October 2021 §2.9.6 (enum value).
 *
 * @api
 */
final readonly class EnumLiteral
{
    public function __construct(
        public string $name,
    ) {
        if (!Name::isValid($name) || in_array(needle: $name, haystack: ['true', 'false', 'null'], strict: true)) {
            throw InvalidDocumentNameException::notAName(element: DocumentElement::EnumLiteral, name: $name);
        }
    }
}
