<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidImplementationException ────────────────────────
// An object type does not implement an interface as required (code 2611).
// ─────────────────────────────────────────────────────────────────────

/**
 * An object type that does not implement an interface as GraphQL requires:
 * a field missing, a field of another type, an argument missing or of
 * another type, a required argument added.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2611
 * (GqlCode::InvalidImplementation). Its private constructor fixes the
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
 * use KaririCode\GraphQL\Core\Type\InterfaceType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\InvalidImplementationException;
 *
 * $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
 * $user = new ObjectType('User', [new FieldDefinition('name', 'String')], interfaces: [$node]);
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('me', $user)]));
 * } catch (InvalidImplementationException $refused) {
 *     assert($refused->coordinate === 'User.id' && $refused->interface === 'Node');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); §3.6.1 (IsValidImplementation); KaririCode Specification
 * 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidImplementationException extends ConfigurationBase implements SchemaException
{
    /** The schema coordinate of the field or argument of the object type, such as User.posts(first:). */
    public private(set) string $coordinate = '';

    /** The name of the interface. */
    public private(set) string $interface = '';

    /** The type the object type gives it; empty when the rule is not about types. */
    public private(set) string $actual = '';

    /** The type the interface gives it; empty when the rule is not about types. */
    public private(set) string $expected = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidImplementation, message: $message);
    }

    public static function fieldMissing(string $coordinate, string $interface): self
    {
        $failure = new self('Field ' . self::quote($coordinate) . ' is missing, but interface ' . self::quote($interface) . ' defines it.');
        $failure->coordinate = $coordinate;
        $failure->interface = $interface;

        return $failure;
    }

    public static function fieldTypeMismatch(string $coordinate, string $interface, string $actual, string $expected): self
    {
        $failure = new self('Field ' . self::quote($coordinate) . ' returns ' . self::quote($actual) . ', not ' . self::quote($expected) . ' or a subtype of it, as interface ' . self::quote($interface) . ' requires.');
        $failure->coordinate = $coordinate;
        $failure->interface = $interface;
        $failure->actual = $actual;
        $failure->expected = $expected;

        return $failure;
    }

    public static function argumentMissing(string $coordinate, string $interface): self
    {
        $failure = new self('Argument ' . self::quote($coordinate) . ' is missing, but interface ' . self::quote($interface) . ' defines it.');
        $failure->coordinate = $coordinate;
        $failure->interface = $interface;

        return $failure;
    }

    public static function argumentTypeMismatch(string $coordinate, string $interface, string $actual, string $expected): self
    {
        $failure = new self('Argument ' . self::quote($coordinate) . ' takes ' . self::quote($actual) . ', not ' . self::quote($expected) . ', as interface ' . self::quote($interface) . ' requires.');
        $failure->coordinate = $coordinate;
        $failure->interface = $interface;
        $failure->actual = $actual;
        $failure->expected = $expected;

        return $failure;
    }

    public static function requiredArgumentAdded(string $coordinate, string $interface): self
    {
        $failure = new self('Argument ' . self::quote($coordinate) . ' is required, but interface ' . self::quote($interface) . ' does not define it.');
        $failure->coordinate = $coordinate;
        $failure->interface = $interface;

        return $failure;
    }
}
