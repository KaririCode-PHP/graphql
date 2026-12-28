<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidLocationException ──────────────────────────────
// A source location starts before line 1 or column 1 (code 2632).
// ─────────────────────────────────────────────────────────────────────

/**
 * A source location of the document whose line or column is below 1: the
 * parser that built the document got it wrong (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2632
 * (GqlCode::InvalidLocation). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * InvalidOperationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\GraphQL\Core\Language\Location;
 * use KaririCode\GraphQL\Exception\InvalidLocationException;
 *
 * try {
 *     new Location(line: 0, column: 3);
 * } catch (InvalidLocationException $refused) {
 *     assert($refused->locationLine === 0 && $refused->locationColumn === 3);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §7.1.2 (error locations); KaririCode
 * Specification 4.8.1 §8.4; ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidLocationException extends ConfigurationBase implements InvalidOperationException
{
    /** The line that was given; named so, since Exception::$line is the line that threw. */
    public private(set) int $locationLine = 0;

    /** The column that was given. */
    public private(set) int $locationColumn = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidLocation, message: $message);
    }

    public static function belowOne(int $line, int $column): self
    {
        $failure = new self('The lines and columns of a source location start at 1.');
        $failure->locationLine = $line;
        $failure->locationColumn = $column;

        return $failure;
    }
}
