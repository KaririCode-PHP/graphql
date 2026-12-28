<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\GraphQL\Core\Error\GraphQLError;

// ── Exception: InvalidOutputValueException ───────────────────────────
// A resolved value its field type cannot represent (code 2641).
// ─────────────────────────────────────────────────────────────────────

/**
 * A value a resolver returned that the type of its field cannot
 * represent: a scalar or enum value of another kind, something other than
 * an iterable for a list, an object that is not of the field's type, an
 * abstract type that resolves to none of its object types. The resolver
 * or the schema of the application is what needs fixing, so the failure is
 * a kariricode/contract Configuration failure; the response error keeps
 * extensions.code INTERNAL_SERVER_ERROR.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009), code GQL_2641 (GqlCode::InvalidOutputValue): its private
 * constructor fixes the code; each named constructor states one rule. A
 * message names the field and the types, never the value, which lives in
 * $value (E-047); the client message is the same sentence.
 *
 * Preconditions: built only by its named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Type\Scalars;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\InvalidOutputValueException;
 *
 * try {
 *     Scalars::int()->serialize('abc');
 * } catch (InvalidOutputValueException $refused) {
 *     assert($refused->errorCode === GqlCode::InvalidOutputValue);
 *     assert($refused->value === 'abc');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3.5 (result coercion) and §6.4.3
 * (value completion); KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-009.
 *
 * @api
 */
final class InvalidOutputValueException extends ConfigurationBase implements CoercionException
{
    /** The field whose value was refused, as Type.field; empty when a scalar refused it on its own. */
    public private(set) string $field = '';

    /** The type that refused the value. */
    public private(set) string $type = '';

    /** The refused value as the resolver returned it; null when the rule is not about one. */
    public private(set) mixed $value = null;

    private string $clientText;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidOutputValue, message: $message);
        $this->clientText = $message;
    }

    // ── The executor completing a field ──────────────────────────────────

    public static function notCompletable(string $field, string $type): self
    {
        $failure = new self("Field {$field} has a type the executor cannot complete.");
        $failure->field = $field;
        $failure->type = $type;

        return $failure;
    }

    public static function notIterable(string $field, mixed $value): self
    {
        $failure = new self("Expected an iterable for the list field {$field}, got " . get_debug_type($value) . '.');
        $failure->field = $field;
        $failure->value = $value;

        return $failure;
    }

    public static function notOfObjectType(string $field, string $type, mixed $value): self
    {
        $failure = new self("Expected a value of type \"{$type}\" for the field {$field}.");
        $failure->field = $field;
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    public static function unresolvedAbstractType(string $field, string $type, mixed $value): self
    {
        $failure = new self("Abstract type \"{$type}\" must resolve to one of its object types for the field {$field}.");
        $failure->field = $field;
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    // ── A scalar or an enum refusing a value ─────────────────────────────

    public static function notAnInteger(mixed $value): self
    {
        $failure = new self('Int cannot represent a non-integer value of type ' . get_debug_type($value) . '.');
        $failure->type = 'Int';
        $failure->value = $value;

        return $failure;
    }

    public static function outside32Bits(mixed $value): self
    {
        $failure = new self('Int cannot represent a value outside the signed 32-bit range.');
        $failure->type = 'Int';
        $failure->value = $value;

        return $failure;
    }

    public static function notAFloat(mixed $value): self
    {
        $failure = new self('Float cannot represent a non-numeric value of type ' . get_debug_type($value) . '.');
        $failure->type = 'Float';
        $failure->value = $value;

        return $failure;
    }

    public static function notAString(mixed $value): self
    {
        $failure = new self('String cannot represent a value of type ' . get_debug_type($value) . '.');
        $failure->type = 'String';
        $failure->value = $value;

        return $failure;
    }

    public static function notABoolean(mixed $value): self
    {
        $failure = new self('Boolean cannot represent a non-boolean value of type ' . get_debug_type($value) . '.');
        $failure->type = 'Boolean';
        $failure->value = $value;

        return $failure;
    }

    /** A scalar that cannot represent the value: ID, or a custom scalar of the application. */
    public static function notRepresentable(mixed $value, string $type): self
    {
        $failure = new self("{$type} cannot represent a value of type " . get_debug_type($value) . '.');
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    public static function notAnEnumValue(mixed $value, string $type): self
    {
        $failure = new self("Enum \"{$type}\" cannot represent a value of type " . get_debug_type($value) . '.');
        $failure->type = $type;
        $failure->value = $value;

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
