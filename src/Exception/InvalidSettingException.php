<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidSettingException ───────────────────────────────
// A setting of the package is refused (code 2690).
// ─────────────────────────────────────────────────────────────────────

/**
 * A setting of the package that is refused: a DataLoader batch size or an
 * execution limit below 1.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2690
 * (GqlCode::InvalidSetting). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 * use KaririCode\GraphQL\Core\Execution\ExecutionLimits;
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\InvalidSettingException;
 *
 * try {
 *     new ExecutionLimits(maxDepth: 0);
 * } catch (InvalidSettingException $refused) {
 *     assert($refused->errorCode === GqlCode::InvalidSetting && $refused->value === 0);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-006, ADR-007; KaririCode Specification 4.8.1 §8.4;
 * ADR-004, ADR-009.
 *
 * @api
 */
final class InvalidSettingException extends ConfigurationBase implements GraphQLException
{
    /** The value that was refused. */
    public private(set) int $value = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidSetting, message: $message);
    }

    public static function maxBatchSizeBelowOne(int $value): self
    {
        $failure = new self('Invalid DataLoader setting: maxBatchSize must be at least 1.');
        $failure->value = $value;

        return $failure;
    }

    public static function maxDepthBelowOne(int $value): self
    {
        $failure = new self('Invalid ExecutionLimits setting: maxDepth must be at least 1.');
        $failure->value = $value;

        return $failure;
    }

    public static function maxFieldsBelowOne(int $value): self
    {
        $failure = new self('Invalid ExecutionLimits setting: maxFields must be at least 1.');
        $failure->value = $value;

        return $failure;
    }

    public static function maxValuesBelowOne(int $value): self
    {
        $failure = new self('Invalid ExecutionLimits setting: maxValues must be at least 1.');
        $failure->value = $value;

        return $failure;
    }

    public static function maxNameLengthBelowOne(int $value): self
    {
        $failure = new self('Invalid ExecutionLimits setting: maxNameLength must be at least 1.');
        $failure->value = $value;

        return $failure;
    }
}
