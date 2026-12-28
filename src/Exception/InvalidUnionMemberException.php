<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidUnionMemberException ───────────────────────────
// A union includes a type that is not an object type (code 2609).
// ─────────────────────────────────────────────────────────────────────

/**
 * A union member that is not an object type.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2609
 * (GqlCode::InvalidUnionMember). Its private constructor fixes the code;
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
 * use KaririCode\GraphQL\Core\Type\InterfaceType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Core\Type\UnionType;
 * use KaririCode\GraphQL\Exception\InvalidUnionMemberException;
 *
 * $node = new InterfaceType('Node', [new FieldDefinition('id', 'ID')]);
 * $search = new UnionType('SearchResult', [$node]);
 *
 * try {
 *     new Schema(new ObjectType('Query', [new FieldDefinition('hit', $search)]));
 * } catch (InvalidUnionMemberException $refused) {
 *     assert($refused->union === 'SearchResult' && $refused->member === 'Node');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidUnionMemberException extends ConfigurationBase implements SchemaException
{
    /** The name of the union. */
    public private(set) string $union = '';

    /** The name of the member that is not an object type. */
    public private(set) string $member = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidUnionMember, message: $message);
    }

    public static function notAnObject(string $union, string $member): self
    {
        $failure = new self('Union ' . self::quote($union) . ' can only include object types; ' . self::quote($member) . ' is not one.');
        $failure->union = $union;
        $failure->member = $member;

        return $failure;
    }
}
