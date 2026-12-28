<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\GraphQL\Contract\ClientSafe;
use KaririCode\GraphQL\Core\Error\ErrorText;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Error\ValuePrinter;
use Throwable;

// ── Exception: InvalidInputValueException ────────────────────────────
// A variable or argument value its type refuses (code 2640).
// ─────────────────────────────────────────────────────────────────────

/**
 * An input value of the request that its type refuses: a variable or an
 * argument that is missing, null or of another kind, an input object
 * field that is missing, unknown or null, a scalar or enum value out of
 * range. The client sent it, so the failure is a kariricode/contract
 * Validation failure, and the response error says what to fix with
 * extensions.code BAD_USER_INPUT.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009), code GQL_2640 (GqlCode::InvalidInputValue): its private
 * constructor fixes the code; each named constructor states one rule.
 * getMessage() states the rule with the names the schema defines; the
 * refused value stays out of it (E-047) and lives in $value. The client
 * message, which goes back only to the client that sent the value, prints
 * it the way graphql-js does: "Variable "$id" got invalid value 1.5; Int
 * cannot represent non-integer value: 1.5". A rule about a variable or an
 * argument keeps the failure about the value as its previous exception.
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
 * use KaririCode\GraphQL\Exception\InvalidInputValueException;
 *
 * try {
 *     Scalars::int()->parseValue(1.5);
 * } catch (InvalidInputValueException $refused) {
 *     assert($refused->clientMessage() === 'Int cannot represent non-integer value: 1.5');
 *     assert($refused->value === 1.5);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3.5 (scalars), §3.10 (input
 * coercion), §6.1.2 (coercing variable values) and §6.4.1 (coercing field
 * arguments); KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-009.
 *
 * @api
 */
final class InvalidInputValueException extends ValidationException implements CoercionException
{
    /** The variable the rule is about, without "$"; empty when it is not about one. */
    public private(set) string $variable = '';

    /** The argument the rule is about; empty when it is not about one. */
    public private(set) string $argument = '';

    /** The input object field the rule is about; empty when it is not about one. */
    public private(set) string $field = '';

    /** The type the rule names, as GraphQL writes it: ID!, [Int], Color. */
    public private(set) string $type = '';

    /** Where the refused value sits in a variable's value, such as input.tags[2]; empty in a literal. */
    public private(set) string $path = '';

    /** The refused value as the client sent it; null when the rule is about a missing value. */
    public private(set) mixed $value = null;

    private string $clientText;

    private function __construct(string $message, string $clientText, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: GqlCode::InvalidInputValue, message: $message, previous: $previous);
        $this->clientText = ErrorText::message($clientText);
    }

    // ── The variables and arguments of the request ───────────────────────

    public static function variableNotProvided(string $variable, string $type): self
    {
        $failure = new self('A variable of required type ' . self::quote($type) . ' was not provided.', "Variable \"\${$variable}\" of required type \"{$type}\" was not provided.");
        $failure->variable = $variable;
        $failure->type = $type;

        return $failure;
    }

    public static function variableInvalid(string $variable, InvalidInputValueException $previous): self
    {
        $failure = new self(message: 'A variable got an invalid value.', clientText: "Variable \"\${$variable}\" got invalid value " . $previous->clientText, previous: $previous);
        $failure->variable = $variable;

        return $failure;
    }

    public static function argumentNotProvided(string $argument, string $type): self
    {
        $failure = new self('Argument ' . self::quote($argument) . ' of required type ' . self::quote($type) . ' was not provided.', "Argument \"{$argument}\" of required type \"{$type}\" was not provided.");
        $failure->argument = $argument;
        $failure->type = $type;

        return $failure;
    }

    public static function argumentInvalid(string $argument, InvalidInputValueException $previous): self
    {
        $failure = new self(message: 'Argument ' . self::quote($argument) . ' has an invalid value.', clientText: "Argument \"{$argument}\" has invalid value " . $previous->clientText, previous: $previous);
        $failure->argument = $argument;

        return $failure;
    }

    public static function argumentNull(string $argument, string $type): self
    {
        $failure = new self('Argument ' . self::quote($argument) . ' of non-null type ' . self::quote($type) . ' must not be null.', "Argument \"{$argument}\" of non-null type \"{$type}\" must not be null.");
        $failure->argument = $argument;
        $failure->type = $type;

        return $failure;
    }

    // ── A value inside a variable or a literal ───────────────────────────

    public static function nullForNonNull(mixed $value, string $path, string $type): self
    {
        $rule = 'Expected non-nullable type "' . $type . '" not to be null.';
        $failure = new self($rule, self::where($value, $path) . $rule);
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    public static function notAnEnumLiteral(mixed $value, string $type): self
    {
        $rule = 'Enum "' . $type . '" cannot represent non-enum value.';
        $failure = new self($rule, self::where($value, '') . $rule);
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    public static function unexpectedEnumLiteral(mixed $value, string $type): self
    {
        $rule = 'Expected type "' . $type . '".';
        $failure = new self('An enum literal was given where type ' . self::quote($type) . ' expects another value.', self::where($value, '') . $rule);
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    public static function notAnInputType(mixed $value, string $path, string $type): self
    {
        $rule = 'Expected an input type, found ' . $type . '.';
        $failure = new self($rule, self::where($value, $path) . $rule);
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    public static function notAnObject(mixed $value, string $path, string $type): self
    {
        $rule = 'Expected type "' . $type . '" to be an object.';
        $failure = new self($rule, self::where($value, $path) . $rule);
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    public static function undefinedField(mixed $value, string $path, string $field, string $type): self
    {
        $failure = new self('The value names a field that type ' . self::quote($type) . ' does not define.', self::where($value, $path) . 'Field "' . ErrorText::name($field) . "\" is not defined by type \"{$type}\".");
        $failure->field = $field;
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    public static function fieldNotProvided(mixed $value, string $path, string $field, string $type): self
    {
        $rule = 'Field "' . $field . '" of required type "' . $type . '" was not provided.';
        $failure = new self($rule, self::where($value, $path) . $rule);
        $failure->field = $field;
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    public static function fieldNull(mixed $value, string $field, string $type): self
    {
        $rule = 'Field "' . $field . '" of non-null type "' . $type . '" must not be null.';
        $failure = new self($rule, self::where($value, '') . $rule);
        $failure->field = $field;
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    /** The leaf type refused the value; a ClientSafe refusal says why, any other says only which type. */
    public static function notParsed(mixed $value, string $path, string $type, Throwable $previous): self
    {
        $why = $previous instanceof ClientSafe ? $previous->clientMessage() : 'Expected type "' . $type . '".';
        $failure = new self(message: 'Leaf type ' . self::quote($type) . ' refused the value.', clientText: self::where($value, $path) . $why, previous: $previous);
        $failure->type = $type;
        $failure->path = $path;
        $failure->value = $value;

        return $failure;
    }

    // ── A scalar or an enum refusing a value ─────────────────────────────

    public static function notAnInteger(mixed $value): self
    {
        $failure = new self('Int cannot represent a non-integer value.', 'Int cannot represent non-integer value: ' . ValuePrinter::print($value));
        $failure->type = 'Int';
        $failure->value = $value;

        return $failure;
    }

    public static function outside32Bits(mixed $value): self
    {
        $failure = new self('Int cannot represent a value outside the signed 32-bit range.', 'Int cannot represent non 32-bit signed integer value: ' . ValuePrinter::print($value));
        $failure->type = 'Int';
        $failure->value = $value;

        return $failure;
    }

    public static function notAFloat(mixed $value): self
    {
        $failure = new self('Float cannot represent a non-numeric value.', 'Float cannot represent non numeric value: ' . ValuePrinter::print($value));
        $failure->type = 'Float';
        $failure->value = $value;

        return $failure;
    }

    public static function notAString(mixed $value): self
    {
        $failure = new self('String cannot represent a non-string value.', 'String cannot represent a non string value: ' . ValuePrinter::print($value));
        $failure->type = 'String';
        $failure->value = $value;

        return $failure;
    }

    public static function notABoolean(mixed $value): self
    {
        $failure = new self('Boolean cannot represent a non-boolean value.', 'Boolean cannot represent a non boolean value: ' . ValuePrinter::print($value));
        $failure->type = 'Boolean';
        $failure->value = $value;

        return $failure;
    }

    /** A scalar that cannot represent the value: ID, or a custom scalar of the application. */
    public static function notRepresentable(mixed $value, string $type): self
    {
        $failure = new self('Scalar ' . self::quote($type) . ' cannot represent the value.', $type . ' cannot represent value: ' . ValuePrinter::print($value));
        $failure->type = $type;
        $failure->value = $value;

        return $failure;
    }

    public static function notAnEnumValue(mixed $value, string $type): self
    {
        $failure = new self('The value does not exist in enum ' . self::quote($type) . '.', 'Value ' . ValuePrinter::print($value) . " does not exist in \"{$type}\" enum.");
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
        return ['code' => GraphQLError::BAD_USER_INPUT];
    }

    /** The printed value and, inside a variable's value, where it sits: '1.5 at "input.size"; '. */
    private static function where(mixed $value, string $path): string
    {
        $at = str_contains($path, '.') || str_contains($path, '[') ? " at \"{$path}\"" : '';

        return ValuePrinter::print($value) . $at . '; ';
    }
}
