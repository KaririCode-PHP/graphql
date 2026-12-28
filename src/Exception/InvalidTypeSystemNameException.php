<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Enum\SchemaElement;

// ── Exception: InvalidTypeSystemNameException ────────────────────────
// A name of the schema is not a GraphQL name (code 2601).
// ─────────────────────────────────────────────────────────────────────

/**
 * A type, field, argument, enum value or input field of the schema whose
 * name is not a GraphQL name.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2601
 * (GqlCode::InvalidTypeSystemName). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * SchemaException, so a catch of that name takes it with the other
 * failures of its block.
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
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\InvalidTypeSystemNameException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('order-total', 'Int')]));
 * } catch (InvalidTypeSystemNameException $refused) {
 *     assert($refused->name === 'order-total');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); GraphQL §2.1.9 (names); KaririCode Specification 4.8.1
 * §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidTypeSystemNameException extends ConfigurationBase implements SchemaException
{
    /** The kind of element the name belongs to. */
    public private(set) SchemaElement $element = SchemaElement::ObjectType;

    /** The name that was refused. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidTypeSystemName, message: $message);
    }

    public static function notAName(SchemaElement $element, string $name): self
    {
        $failure = new self(ucfirst($element->label()) . ' name ' . self::quote($name) . ' is not a GraphQL name: a letter or "_" followed by letters, digits or "_".');
        $failure->element = $element;
        $failure->name = $name;

        return $failure;
    }
}
