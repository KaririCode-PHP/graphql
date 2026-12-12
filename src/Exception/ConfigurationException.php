<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ConfigurationException ────────────────────────────────
// A setting is out of range (code 2690).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a setting outside its range, such as a depth limit below 1 or
 * a DataLoader batch size below 1.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ConfigurationException::invalidSetting('ExecutionLimits', 'maxDepth must be at least 1');
 *
 * References: ADR-004; ADR-007.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements GraphQLException
{
    public static function invalidSetting(string $component, string $reason): self
    {
        return new self(GqlCode::InvalidSetting, "Invalid {$component} setting: {$reason}.");
    }
}
