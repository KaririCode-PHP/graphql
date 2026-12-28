<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\GraphQL\Enum\DocumentElement;

// ── Exception: InvalidDocumentNameException ──────────────────────────
// A name of the operation document is not a GraphQL name (code 2630).
// ─────────────────────────────────────────────────────────────────────

/**
 * A name of the operation document that is not a GraphQL name. The
 * document is what the request sent, so the name stays out of the message
 * (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Protocol failure, code GQL_2630
 * (GqlCode::InvalidDocumentName). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * InvalidOperationException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message names
 * what the schema defines, never a value of a request.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\InvalidDocumentNameException;
 *
 * try {
 *     new Field('user', alias: '1st');
 * } catch (InvalidDocumentNameException $refused) {
 *     assert($refused->errorCode === GqlCode::InvalidDocumentName);
 *     assert($refused->name === '1st');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §2.1.9 (names); KaririCode
 * Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidDocumentNameException extends ProtocolException implements InvalidOperationException
{
    /** The part of the document the name belongs to. */
    public private(set) DocumentElement $element = DocumentElement::Field;

    /** The name that was refused. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidDocumentName, message: $message);
    }

    public static function notAName(DocumentElement $element, string $name): self
    {
        $failure = new self(ucfirst($element->label()) . ' name is not a GraphQL name: a letter or "_" followed by letters, digits or "_".');
        $failure->element = $element;
        $failure->name = $name;

        return $failure;
    }
}
