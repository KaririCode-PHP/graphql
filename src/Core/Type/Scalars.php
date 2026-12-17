<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Type;

use KaririCode\GraphQL\Core\Error\ValuePrinter;
use KaririCode\GraphQL\Exception\CoercionException;
use Stringable;

// ── Type: Scalars ────────────────────────────────────────────────────
// The coercion rules of the five built-in scalars.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the built-in scalars with the coercion rules of the GraphQL
 * specification. Results (serialize) accept what converts without loss:
 * an Int from an integral float or an integer string, a String from a
 * number or a boolean. Inputs (parse) are strict: an Int only from an
 * integer (or an integral float, as JSON decoding yields), a String only
 * from a string, a Boolean only from a boolean, an ID from a string or an
 * integer. Int stays within 32 bits. An output error names the type of
 * the value, never the value, which may be data the client was not meant
 * to see; an input error quotes the input, which the client sent.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless; the factories return new immutable values.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Scalars::int()->serialize(7.0);   // 7
 *     Scalars::int()->parseValue('7');  // CoercionException: Int cannot represent non-integer value: "7"
 *
 * References: GraphQL October 2021 §3.5.1–§3.5.5.
 *
 * @api
 */
final class Scalars
{
    private const int INT_MIN = -2147483648;

    private const int INT_MAX = 2147483647;

    public static function int(): ScalarType
    {
        return new ScalarType(name: 'Int', serializer: self::serializeInt(...), parser: self::parseInt(...), description: 'A signed 32-bit integer.');
    }

    public static function float(): ScalarType
    {
        return new ScalarType(name: 'Float', serializer: self::serializeFloat(...), parser: self::parseFloat(...), description: 'A signed double-precision floating-point value.');
    }

    public static function string(): ScalarType
    {
        return new ScalarType(name: 'String', serializer: self::serializeString(...), parser: self::parseString(...), description: 'UTF-8 text.');
    }

    public static function boolean(): ScalarType
    {
        return new ScalarType(name: 'Boolean', serializer: self::serializeBoolean(...), parser: self::parseBoolean(...), description: 'true or false.');
    }

    public static function id(): ScalarType
    {
        return new ScalarType(name: 'ID', serializer: self::serializeId(...), parser: self::parseId(...), description: 'A unique identifier, serialized as a string.');
    }

    private static function serializeInt(mixed $value): int
    {
        /** @var mixed $number */
        $number = match (true) {
            is_bool($value) => (int) $value,
            is_string($value) && preg_match('/\A-?(?:0|[1-9][0-9]{0,18})\z/', $value) === 1 => (float) $value,
            default => $value,
        };

        if (!is_int($number) && !self::isIntegral($number)) {
            throw CoercionException::invalidOutput('Int cannot represent a non-integer value of type ' . get_debug_type($value) . '.');
        }

        return self::within32Bits($number) ?? throw CoercionException::invalidOutput('Int cannot represent a value outside the signed 32-bit range.');
    }

    private static function parseInt(mixed $value): int
    {
        if (!is_int($value) && !self::isIntegral($value)) {
            throw CoercionException::invalidInput('Int cannot represent non-integer value: ' . ValuePrinter::print($value));
        }

        return self::within32Bits($value) ?? throw CoercionException::invalidInput('Int cannot represent non 32-bit signed integer value: ' . ValuePrinter::print($value));
    }

    private static function serializeFloat(mixed $value): float
    {
        $number = match (true) {
            is_bool($value) => $value ? 1.0 : 0.0,
            is_string($value) && is_numeric($value) => (float) $value,
            default => $value,
        };

        if (is_int($number)) {
            return (float) $number;
        }

        if (!is_float($number) || !is_finite($number)) {
            throw CoercionException::invalidOutput('Float cannot represent a non-numeric value of type ' . get_debug_type($value) . '.');
        }

        return $number;
    }

    private static function parseFloat(mixed $value): float
    {
        if (is_int($value)) {
            return (float) $value;
        }

        if (!is_float($value) || !is_finite($value)) {
            throw CoercionException::invalidInput('Float cannot represent non numeric value: ' . ValuePrinter::print($value));
        }

        return $value;
    }

    private static function serializeString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) && is_finite($value) => (string) $value,
            $value instanceof Stringable => (string) $value,
            default => throw CoercionException::invalidOutput('String cannot represent a value of type ' . get_debug_type($value) . '.'),
        };
    }

    private static function parseString(mixed $value): string
    {
        return is_string($value) ? $value : throw CoercionException::invalidInput('String cannot represent a non string value: ' . ValuePrinter::print($value));
    }

    private static function serializeBoolean(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            is_int($value) => $value !== 0,
            is_float($value) && is_finite($value) => $value !== 0.0,
            default => throw CoercionException::invalidOutput('Boolean cannot represent a non-boolean value of type ' . get_debug_type($value) . '.'),
        };
    }

    private static function parseBoolean(mixed $value): bool
    {
        return is_bool($value) ? $value : throw CoercionException::invalidInput('Boolean cannot represent a non boolean value: ' . ValuePrinter::print($value));
    }

    private static function serializeId(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            $value instanceof Stringable => (string) $value,
            default => throw CoercionException::invalidOutput('ID cannot represent a value of type ' . get_debug_type($value) . '.'),
        };
    }

    private static function parseId(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            default => throw CoercionException::invalidInput('ID cannot represent value: ' . ValuePrinter::print($value)),
        };
    }

    /**
     * True for a finite float without a fractional part, which JSON
     * decoding produces for 1.0.
     *
     * @psalm-assert-if-true float $value
     *
     * @phpstan-assert-if-true float $value
     */
    private static function isIntegral(mixed $value): bool
    {
        return is_float($value) && is_finite($value) && fmod($value, 1.0) === 0.0;
    }

    /** The value as an int when it lies within the signed 32-bit range, else null. */
    private static function within32Bits(int|float $value): ?int
    {
        return $value < self::INT_MIN || $value > self::INT_MAX ? null : (int) $value;
    }
}
