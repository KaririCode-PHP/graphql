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
 *     new Field('users', arguments: ['status' => new EnumLiteral('ACTIVE')], selectionSet: [new Field('id')]);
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
