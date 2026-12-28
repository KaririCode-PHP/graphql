<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnsupportedRequestException ───────────────────────────
// The normalizer was given a request it does not claim (code 2680).
// ─────────────────────────────────────────────────────────────────────

/**
 * GraphQLNormalizer::normalize() received a request that canNormalize()
 * would refuse. The router asks canNormalize() first, so this marks a
 * caller that skipped that step (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-009): a kariricode/contract Configuration failure, code GQL_2680
 * (GqlCode::UnsupportedRequest). Its private constructor fixes the code;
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
 * use KaririCode\GraphQL\Exception\GqlCode;
 * use KaririCode\GraphQL\Exception\UnsupportedRequestException;
 * use KaririCode\GraphQL\Integration\GraphQLNormalizer;
 *
 * try {
 *     (new GraphQLNormalizer())->normalize(new stdClass());
 * } catch (UnsupportedRequestException $refused) {
 *     assert($refused->errorCode === GqlCode::UnsupportedRequest);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002; KaririCode Specification 4.8.1 §8.4; ADR-004,
 * ADR-009.
 *
 * @api
 */
final class UnsupportedRequestException extends ConfigurationBase implements GraphQLException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GqlCode::UnsupportedRequest, message: $message);
    }

    public static function notAGraphQLRequest(): self
    {
        return new self('The request is not a PSR-7 server request carrying a parsed operation, or it sends a mutation without POST.');
    }
}
