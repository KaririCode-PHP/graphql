<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Enum\SchemaElement;

// ── Exception: EmptyTypeException ────────────────────────────────────
// A named type defines no member (code 2606).
// ─────────────────────────────────────────────────────────────────────

/**
 * An object, interface or input type without fields, a union without
 * members or an enum without values.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2606
 * (GqlCode::EmptyType). Its private constructor fixes the code; each named
 * constructor states one rule. It implements SchemaException, so a catch
 * of that name takes it with the other failures of its block.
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
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\EmptyTypeException;
 *
 * try {
 *     new Schema(new ObjectType('Query', []));
 * } catch (EmptyTypeException $refused) {
 *     assert($refused->typeName === 'Query');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class EmptyTypeException extends ConfigurationBase implements SchemaException
{
    /** The kind of the type. */
    public private(set) SchemaElement $element = SchemaElement::ObjectType;

    /** The name of the type. */
    public private(set) string $typeName = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::EmptyType, message: $message);
    }

    public static function of(SchemaElement $element, string $typeName): self
    {
        $failure = new self(ucfirst($element->label()) . ' ' . self::quote($typeName) . ' must define at least one ' . $element->memberLabel() . '.');
        $failure->element = $element;
        $failure->typeName = $typeName;

        return $failure;
    }
}
