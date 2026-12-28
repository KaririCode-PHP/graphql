<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnknownTypeException ──────────────────────────────────
// A type reference names no type of the schema (code 2604).
// ─────────────────────────────────────────────────────────────────────

/**
 * A reference to a type that the schema does not define.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2604
 * (GqlCode::UnknownType). Its private constructor fixes the code; each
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
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\UnknownTypeException;
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('user', 'Usr')]));
 * } catch (UnknownTypeException $refused) {
 *     assert($refused->typeName === 'Usr' && $refused->coordinate === 'Query.user');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class UnknownTypeException extends ConfigurationBase implements SchemaException
{
    /** The name of the missing type. */
    public private(set) string $typeName = '';

    /** The schema coordinate of the reference, such as User.posts; empty when the reference has none. */
    public private(set) string $coordinate = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::UnknownType, message: $message);
    }

    public static function referencedBy(string $typeName, string $coordinate): self
    {
        $failure = new self('Type ' . self::quote($typeName) . ' referenced by ' . self::quote($coordinate) . ' is not defined in the schema.');
        $failure->typeName = $typeName;
        $failure->coordinate = $coordinate;

        return $failure;
    }

    public static function notInSchema(string $typeName): self
    {
        $failure = new self('Type ' . self::quote($typeName) . ' is not defined in the schema.');
        $failure->typeName = $typeName;

        return $failure;
    }
}
