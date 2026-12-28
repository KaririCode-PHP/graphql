<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Error;

use KaririCode\GraphQL\Core\Language\EnumLiteral;
use KaririCode\GraphQL\Core\Language\Variable;

// ── Error: ValuePrinter ──────────────────────────────────────────────
// Writes an input value into an error message, short and on one line.
// ─────────────────────────────────────────────────────────────────────

/**
 * Prints a value the client sent (a variable value, an argument literal)
 * the way GraphQL writes literals: strings quoted and escaped, lists in
 * brackets, maps in braces, enum literals bare, variables with "$". Each
 * string is cut to 64 characters and nesting to three levels, so an
 * error message stays short and on one line whatever the input. An
 * object prints as its type, never its content.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\Error\ValuePrinter;
 *
 * $printed = ValuePrinter::print(['ids' => [1, 2], 'name' => "a\nb"]);
 *
 * assert($printed === '{ids: [1, 2], name: "a\nb"}');
 * ```
 *
 * References: GraphQL October 2021 §2.9 (input values); ADR-005.
 *
 * @api
 */
final class ValuePrinter
{
    private const int MAX_LENGTH = 64;

    private const int MAX_DEPTH = 3;

    public static function print(mixed $value): string
    {
        return self::value($value, 0);
    }

    private static function value(mixed $value, int $depth): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => self::float($value),
            is_string($value) => self::string($value),
            is_array($value) => $depth >= self::MAX_DEPTH ? '[…]' : self::array($value, $depth + 1),
            $value instanceof EnumLiteral => $value->name,
            $value instanceof Variable => '$' . $value->name,
            default => get_debug_type($value),
        };
    }

    private static function float(float $value): string
    {
        if (is_nan($value)) {
            return 'NaN';
        }

        if (is_infinite($value)) {
            return $value === INF ? 'Infinity' : '-Infinity';
        }

        return json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function string(string $value): string
    {
        $cut = mb_strlen($value) > self::MAX_LENGTH;
        $text = $cut ? mb_substr(string: $value, start: 0, length: self::MAX_LENGTH) : $value;

        return json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . ($cut ? '…' : '');
    }

    /** @param array<array-key, mixed> $value */
    private static function array(array $value, int $depth): string
    {
        $items = [];

        /** @var mixed $item Psalm reports a mixed assignment without it; a printed input holds any values (E-077). */
        foreach ($value as $key => $item) {
            $printed = self::value($item, $depth);
            $items[] = array_is_list($value) ? $printed : $key . ': ' . $printed;
        }

        return array_is_list($value) ? '[' . implode(', ', $items) . ']' : '{' . implode(', ', $items) . '}';
    }
}
