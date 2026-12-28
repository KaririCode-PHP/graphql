<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAnOutputTypeException ──────────────────────────────
// A field returns an input type (code 2607).
// ─────────────────────────────────────────────────────────────────────

/**
 * A field whose type is an input object, which only arguments and input
 * fields may have.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2607
 * (GqlCode::NotAnOutputType). Its private constructor fixes the code; each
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
 * use KaririCode\GraphQL\Core\Type\InputObjectType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Exception\NotAnOutputTypeException;
 *
 * $input = new InputObjectType('AuthorInput', [new Argument('name', 'String')]);
 *
 * try {
 *     $author = new FieldDefinition('author', 'AuthorInput');
 *     new Schema(new ObjectType('Query', [$author]), types: [$input]);
 * } catch (NotAnOutputTypeException $refused) {
 *     assert($refused->coordinate === 'Query.author');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3 (type system) and §3.6–§3.10 (type
 * validation); KaririCode Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class NotAnOutputTypeException extends ConfigurationBase implements SchemaException
{
    /** The schema coordinate of the field, such as User.posts. */
    public private(set) string $coordinate = '';

    /** The input type it names. */
    public private(set) string $typeName = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::NotAnOutputType, message: $message);
    }

    public static function at(string $coordinate, string $typeName): self
    {
        $failure = new self('The type of ' . self::quote($coordinate) . ' must be an output type; ' . self::quote($typeName) . ' is an input object.');
        $failure->coordinate = $coordinate;
        $failure->typeName = $typeName;

        return $failure;
    }
}
