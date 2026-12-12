<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\GraphQL\Contract\ClientSafe;

// ── Exception: CoercionException ─────────────────────────────────────
// A value does not fit its GraphQL type (codes 2640–2642).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a value its type cannot coerce: an input value (a variable, an
 * argument) a scalar or enum rejects, a resolved value a leaf type cannot
 * serialize, a null where the schema promised a value. The built-in
 * scalars and enums throw it, and custom scalars may throw it too. Its
 * reason is written by the package and names no internal state, so it is
 * ClientSafe: the response carries the reason, without the
 * "[GQL_NNNN]" prefix of the exception message.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $parse = static fn (mixed $value): string => is_string($value) && preg_match('/\A\d{5}\z/', $value) === 1
 *         ? $value
 *         : throw CoercionException::invalidInput('ZipCode expects five digits.');
 *
 * References: GraphQL October 2021 §3.5 (scalar coercion), §3.9 (enum
 * coercion) and §6.4.3 (value completion); ADR-005.
 *
 * @api
 */
final class CoercionException extends ValidationException implements GraphQLException, ClientSafe
{
    private string $reason = '';

    public static function invalidInput(string $reason): self
    {
        return self::because(GqlCode::InvalidInputValue, $reason);
    }

    public static function invalidOutput(string $reason): self
    {
        return self::because(GqlCode::InvalidOutputValue, $reason);
    }

    public static function nullForNonNull(string $field): self
    {
        return self::because(GqlCode::NullForNonNullField, "Cannot return null for non-nullable field {$field}.");
    }

    #[\Override]
    public function clientMessage(): string
    {
        return $this->reason;
    }

    #[\Override]
    public function extensions(): array
    {
        return ['code' => $this->errorCode === GqlCode::InvalidInputValue ? 'BAD_USER_INPUT' : 'INTERNAL_SERVER_ERROR'];
    }

    private static function because(GqlCode $code, string $reason): self
    {
        $exception = new self($code, $reason);
        $exception->reason = $reason;

        return $exception;
    }
}
