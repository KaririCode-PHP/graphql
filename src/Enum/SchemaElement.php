<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Enum;

// ── Enum: SchemaElement ──────────────────────────────────────────────
// The kinds of element a schema defines, as a failure names them.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the kind of schema element a failure of the type system is about:
 * the six kinds of named type, their fields and arguments, the values of
 * an enum, the members of a union and the interfaces an object implements.
 * A failure keeps the kind as typed data and words its message from it, so
 * no caller writes part of a message (Specification 4.8.1 §8.4).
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
 * use KaririCode\GraphQL\Core\Type\EnumType;
 * use KaririCode\GraphQL\Enum\SchemaElement;
 * use KaririCode\GraphQL\Exception\DuplicateMemberException;
 *
 * try {
 *     new EnumType('Color', ['RED', 'RED']);
 * } catch (DuplicateMemberException $refused) {
 *     assert($refused->element === SchemaElement::EnumValue);
 * }
 * assert(isset($refused));
 * assert(SchemaElement::EnumValue->label() === 'enum value');
 * ```
 *
 * References: GraphQL October 2021 §3 (type system); ADR-009.
 *
 * @api
 */
enum SchemaElement
{
    case ScalarType;
    case ObjectType;
    case InterfaceType;
    case UnionType;
    case EnumType;
    case InputObjectType;
    case Field;
    case Argument;
    case EnumValue;
    case InputField;
    case UnionMember;
    case ImplementedInterface;

    /** The kind in lower case, as a sentence names it: 'type', 'enum value'. */
    public function label(): string
    {
        return match ($this) {
            self::ScalarType => 'scalar',
            self::ObjectType => 'type',
            self::InterfaceType, self::ImplementedInterface => 'interface',
            self::UnionType => 'union',
            self::EnumType => 'enum',
            self::InputObjectType => 'input',
            self::Field => 'field',
            self::Argument => 'argument',
            self::EnumValue => 'enum value',
            self::InputField => 'input field',
            self::UnionMember => 'member',
        };
    }

    /** What a named type of this kind must define at least one of: 'field', 'member type', 'value'. */
    public function memberLabel(): string
    {
        return match ($this) {
            self::UnionType => 'member type',
            self::EnumType => 'value',
            default => 'field',
        };
    }
}
