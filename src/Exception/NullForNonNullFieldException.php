<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Core\Error\GraphQLError;

// ── Exception: NullForNonNullFieldException ──────────────────────────
// A non-null field resolved to null (code 2642).
// ─────────────────────────────────────────────────────────────────────

/**
 * A field of a non-null type whose resolver returned null. The resolver or
 * the schema of the application is what needs fixing, so the failure is a
 * kariricode/contract Configuration failure; the executor reports it at the
 * field and propagates null to the nearest nullable parent (GraphQL
 * §6.4.4), and the response error keeps extensions.code
 * INTERNAL_SERVER_ERROR.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009), code GQL_2642 (GqlCode::NullForNonNullField): its private
 * constructor fixes the code; its named constructor states the rule. The
 * client message is the same sentence, as graphql-js words it.
 *
 * Preconditions: built only by its named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\NonNullType;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 * use KaririCode\GraphQL\Exception\NullForNonNullFieldException;
 *
 * $reported = null;
 * $name = new FieldDefinition('name', new NonNullType('String'));
 * $schema = new Schema(new ObjectType('Query', [$name]));
 * $executor = new Executor($schema, onError: static function (Throwable $e) use (&$reported): void {
 *     $reported = $e;
 * });
 *
 * $result = $executor->execute(new Operation(OperationType::Query, [new Field('name')]));
 *
 * assert($reported instanceof NullForNonNullFieldException && $reported->field === 'Query.name');
 * assert($result->errors[0]->message === 'Cannot return null for non-nullable field Query.name.');
 * ```
 *
 * References: GraphQL October 2021 §6.4.4 (handling field errors);
 * KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-009.
 *
 * @api
 */
final class NullForNonNullFieldException extends ConfigurationBase implements CoercionException
{
    /** The non-null field, as Type.field. */
    public private(set) string $field = '';

    private string $clientText;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::NullForNonNullField, message: $message);
        $this->clientText = $message;
    }

    public static function nullReturned(string $field): self
    {
        $failure = new self("Cannot return null for non-nullable field {$field}.");
        $failure->field = $field;

        return $failure;
    }

    #[\Override]
    public function clientMessage(): string
    {
        return $this->clientText;
    }

    #[\Override]
    public function extensions(): array
    {
        return ['code' => GraphQLError::INTERNAL_SERVER_ERROR];
    }
}
