<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Enum\SchemaElement;

// ── Exception: ReservedTypeSystemNameException ───────────────────────
// A name of the schema is reserved (code 2602).
// ─────────────────────────────────────────────────────────────────────

/**
 * A name of the schema that introspection reserves (it starts with "__"),
 * or an enum value named true, false or null.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2602
 * (GqlCode::ReservedTypeSystemName). Its private constructor fixes the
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
 * use KaririCode\GraphQL\Core\Type\EnumType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\ReservedTypeSystemNameException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [
 *         new FieldDefinition('flag', new EnumType('Flag', ['true', 'false'])),
 *     ]));
 * } catch (ReservedTypeSystemNameException $refused) {
 *     assert($refused->errorCode === GqlCode::ReservedTypeSystemName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class ReservedTypeSystemNameException extends ConfigurationBase implements SchemaException
{
    /** The kind of element the name belongs to. */
    public private(set) SchemaElement $element = SchemaElement::EnumValue;

    /** The reserved name. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::ReservedTypeSystemName, message: $message);
    }

    public static function introspectionPrefix(SchemaElement $element, string $name): self
    {
        $failure = new self(ucfirst($element->label()) . ' name ' . self::quote($name) . ' is reserved: names starting with "__" belong to introspection.');
        $failure->element = $element;
        $failure->name = $name;

        return $failure;
    }

    public static function literalEnumValue(string $name): self
    {
        $failure = new self('Enum value name ' . self::quote($name) . ' is reserved: enum values cannot be true, false or null.');
        $failure->name = $name;

        return $failure;
    }
}
