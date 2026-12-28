<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Error;

// ── Error: ErrorText ─────────────────────────────────────────────────
// Keeps what an error repeats from a request short.
// ─────────────────────────────────────────────────────────────────────

/**
 * Bounds the text an error takes from a request. The client chooses the
 * names in it, and one name may be reported for many fields. message()
 * cuts every name of a finished message at 64 characters, whichever class
 * wrote it, and the message itself at 1024; name() cuts one text, such as
 * a key of a variable, which may hold any character; path() cuts the
 * response keys of a path. "…" marks each cut.
 *
 * @internal
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     ErrorText::path(['orders', 3, $alias]); // $alias cut at 64 characters
 *
 * References: OWASP ASVS 5.0 V4.3.1; ADR-012.
 */
final class ErrorText
{
    private const int MAX_NAME = 64;

    private const int MAX_MESSAGE = 1024;

    public static function message(string $text): string
    {
        if (strlen($text) <= self::MAX_NAME) {
            return $text;
        }

        return self::cut(preg_replace(pattern: '/\w{64}\K\w++/', replacement: '…', subject: $text) ?? $text, self::MAX_MESSAGE);
    }

    public static function name(string $name): string
    {
        return self::cut($name, self::MAX_NAME);
    }

    /**
     * @param list<string|int> $path
     *
     * @return list<string|int>
     */
    public static function path(array $path): array
    {
        return array_map(static fn(string|int $key): string|int => is_string($key) ? self::name($key) : $key, $path);
    }

    /** Reads no more of the text than the cut can need: a character has four bytes at most. */
    private static function cut(string $text, int $length): string
    {
        $text = substr(string: $text, offset: 0, length: 4 * ($length + 1));

        return mb_strlen($text) > $length ? mb_substr(string: $text, start: 0, length: $length) . '…' : $text;
    }
}
