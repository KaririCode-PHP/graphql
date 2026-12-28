<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

// ── Enum: DocumentElement ────────────────────────────────────────────
// The named parts of an operation document, as a failure names them.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the part of an operation document whose name breaks the GraphQL
 * syntax: an operation, a variable, a field, an alias, an argument, a
 * directive, a type condition or an enum literal. A failure keeps the part
 * as typed data and words its message from it, so no caller writes part of
 * a message (Specification 4.8.1 §8.4).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Enum\DocumentElement;
 * use KaririCode\GraphQL\Exception\InvalidDocumentNameException;
 *
 * try {
 *     new Field('user', alias: '1st');
 * } catch (InvalidDocumentNameException $refused) {
 *     assert($refused->element === DocumentElement::Alias);
 * }
 * assert(isset($refused));
 * assert(DocumentElement::TypeCondition->label() === 'type condition');
 * ```
 *
 * References: GraphQL October 2021 §2 (language); ADR-009.
 *
 * @api
 */
enum DocumentElement
{
    case Operation;
    case Variable;
    case Field;
    case Alias;
    case Argument;
    case Directive;
    case TypeCondition;
    case EnumLiteral;

    /** The part in lower case, as a sentence names it: 'type condition'. */
    public function label(): string
    {
        return match ($this) {
            self::Operation => 'operation',
            self::Variable => 'variable',
            self::Field => 'field',
            self::Alias => 'alias',
            self::Argument => 'argument',
            self::Directive => 'directive',
            self::TypeCondition => 'type condition',
            self::EnumLiteral => 'enum literal',
        };
    }
}
