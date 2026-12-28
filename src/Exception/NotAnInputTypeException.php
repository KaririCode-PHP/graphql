<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAnInputTypeException ───────────────────────────────
// An argument or input field takes an output type (code 2608).
// ─────────────────────────────────────────────────────────────────────

/**
 * An argument or input field whose type is an object, interface or union,
 * which only fields may return.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2608
 * (GqlCode::NotAnInputType). Its private constructor fixes the code; each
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
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\NotAnInputTypeException;
 *
 * $user = new ObjectType('User', [new FieldDefinition('id', 'ID')]);
 * $posts = new FieldDefinition('posts', 'String', [new Argument('author', 'User')]);
 *
 * try {
 *     new Schema(new ObjectType('Query', [$posts]), types: [$user]);
 * } catch (NotAnInputTypeException $refused) {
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
final class NotAnInputTypeException extends ConfigurationBase implements SchemaException
{
    /** The schema coordinate of the argument or input field, such as Query.user(id:). */
    public private(set) string $coordinate = '';

    /** The output type it names. */
    public private(set) string $typeName = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::NotAnInputType, message: $message);
    }

    public static function at(string $coordinate, string $typeName): self
    {
        $failure = new self('The type of ' . self::quote($coordinate) . ' must be an input type; ' . self::quote($typeName) . ' is an object, interface or union.');
        $failure->coordinate = $coordinate;
        $failure->typeName = $typeName;

        return $failure;
    }
}
