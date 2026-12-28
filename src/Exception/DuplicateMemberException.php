<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Enum\SchemaElement;

// ── Exception: DuplicateMemberException ──────────────────────────────
// A member of a schema element is defined twice (code 2605).
// ─────────────────────────────────────────────────────────────────────

/**
 * A field, argument, enum value, union member or implemented interface
 * that one element of the schema defines twice.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2605
 * (GqlCode::DuplicateMember). Its private constructor fixes the code; each
 * named constructor states one rule. It implements SchemaException, so a
 * catch of that name takes it with the other failures of its block.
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
 * use KaririCode\GraphQL\Core\Type\EnumType;
 * use KaririCode\GraphQL\Exception\DuplicateMemberException;
 * use KaririCode\GraphQL\Exception\GqlCode;
 *
 * try {
 *     new EnumType('Color', ['RED', 'RED']);
 * } catch (DuplicateMemberException $refused) {
 *     assert($refused->errorCode === GqlCode::DuplicateMember);
 *     assert($refused->owner === 'Color' && $refused->name === 'RED');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class DuplicateMemberException extends ConfigurationBase implements SchemaException
{
    /** The kind of the member. */
    public private(set) SchemaElement $element = SchemaElement::Field;

    /** The schema coordinate of the element that defines it twice. */
    public private(set) string $owner = '';

    /** The name of the member. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::DuplicateMember, message: $message);
    }

    public static function of(SchemaElement $element, string $owner, string $name): self
    {
        $failure = new self(ucfirst($element->label()) . ' ' . self::quote($name) . ' is defined more than once in ' . self::quote($owner) . '.');
        $failure->element = $element;
        $failure->owner = $owner;
        $failure->name = $name;

        return $failure;
    }
}
