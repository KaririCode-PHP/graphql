<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DuplicateTypeException ────────────────────────────────
// Two types of the schema share a name (code 2603).
// ─────────────────────────────────────────────────────────────────────

/**
 * Two different types of the schema that share a name.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2603
 * (GqlCode::DuplicateType). Its private constructor fixes the code; each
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
 * use KaririCode\GraphQL\Exception\DuplicateTypeException;
 *
 * $first = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
 * $second = new ObjectType('User', [new FieldDefinition('name', 'String')]);
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('me', $first)]), types: [$second]);
 * } catch (DuplicateTypeException $refused) {
 *     assert($refused->typeName === 'User');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class DuplicateTypeException extends ConfigurationBase implements SchemaException
{
    /** The name two types share. */
    public private(set) string $typeName = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::DuplicateType, message: $message);
    }

    public static function definedTwice(string $typeName): self
    {
        $failure = new self('Type ' . self::quote($typeName) . ' is defined more than once.');
        $failure->typeName = $typeName;

        return $failure;
    }
}
