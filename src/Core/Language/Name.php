<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Language;

use KaririCode\GraphQL\Enum\DocumentElement;
use KaririCode\GraphQL\Exception\InvalidDocumentNameException;

// ── Language: Name ───────────────────────────────────────────────────
// The GraphQL name syntax.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks the syntax every GraphQL name follows: a letter or underscore,
 * then letters, digits or underscores, ASCII only. The operation model
 * rejects other names when it is built; the schema validator uses the
 * same pattern for the type system.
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
 * use KaririCode\GraphQL\Core\Language\Name;
 *
 * assert(Name::isValid('customer_id'));
 * assert(!Name::isValid('1st'));
 * ```
 *
 * References: GraphQL October 2021 §2.1.9 (names).
 *
 * @api
 */
final class Name
{
    private const string PATTERN = '/\A[_A-Za-z][_0-9A-Za-z]*\z/';

    public static function isValid(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }

    /**
     * Accepts an array key too: a list given where names belong has
     * integer keys, which are not names.
     *
     * @throws InvalidDocumentNameException for a name outside the syntax
     */
    public static function check(DocumentElement $element, int|string $name): void
    {
        if (!is_string($name) || !self::isValid($name)) {
            throw InvalidDocumentNameException::notAName(element: $element, name: (string) $name);
        }
    }
}
