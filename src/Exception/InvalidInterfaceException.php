<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidInterfaceException ─────────────────────────────
// A type implements something that is not an interface (code 2610).
// ─────────────────────────────────────────────────────────────────────

/**
 * An object type that implements a type that is not an interface.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2610
 * (GqlCode::InvalidInterface). Its private constructor fixes the code;
 * each named constructor states one rule. It implements SchemaException,
 * so a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\GraphQL\Exception\InvalidInterfaceException;
 *
 * $post = new ObjectType('Post', [new FieldDefinition('id', 'ID')]);
 * $user = new ObjectType('User', [new FieldDefinition('id', 'ID')], interfaces: [$post]);
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('me', $user)]));
 * } catch (InvalidInterfaceException $refused) {
 *     assert($refused->typeName === 'User' && $refused->interface === 'Post');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidInterfaceException extends ConfigurationBase implements SchemaException
{
    /** The name of the object type. */
    public private(set) string $typeName = '';

    /** The name of what it implements. */
    public private(set) string $interface = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidInterface, message: $message);
    }

    public static function notAnInterface(string $typeName, string $interface): self
    {
        $failure = new self('Type ' . self::quote($typeName) . ' can only implement interfaces; ' . self::quote($interface) . ' is not one.');
        $failure->typeName = $typeName;
        $failure->interface = $interface;

        return $failure;
    }
}
