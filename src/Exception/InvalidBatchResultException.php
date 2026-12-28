<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidBatchResultException ───────────────────────────
// A DataLoader batch function returned no array (code 2650).
// ─────────────────────────────────────────────────────────────────────

/**
 * A DataLoader batch function that returned something other than an array
 * keyed by the requested keys: the application wrote the batch function
 * wrong (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2650
 * (GqlCode::InvalidBatchResult). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\GraphQL\Core\DataLoader\DataLoader;
 * use KaririCode\GraphQL\Exception\InvalidBatchResultException;
 *
 * $customers = new DataLoader(static fn (array $ids): string => 'oops');
 *
 * try {
 *     $customers->load(7)->run();
 * } catch (InvalidBatchResultException $refused) {
 *     assert($refused->type === 'string');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-006; KaririCode Specification 4.8.1 §8.4; ADR-004,
 * ADR-009.
 *
 * @api
 */
final class InvalidBatchResultException extends ConfigurationBase implements GraphQLException
{
    /** The type of what it returned, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::InvalidBatchResult, message: $message);
    }

    public static function notAnArray(string $type): self
    {
        $failure = new self('A DataLoader batch function returned ' . $type . '; it must return an array keyed by the requested keys.');
        $failure->type = $type;

        return $failure;
    }
}
