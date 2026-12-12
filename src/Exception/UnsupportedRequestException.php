<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: UnsupportedRequestException ───────────────────────────
// The router normalizer was asked for a request it does not claim.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised by GraphQLNormalizer::normalize() for a request that
 * canNormalize() rejects: not a PSR-7 server request, no parsed
 * operation in its attributes, or a mutation sent with a method other
 * than POST.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     if (!$normalizer->canNormalize($request)) {
 *         // another normalizer handles it; normalize() would throw this
 *     }
 *
 * References: kariricode/router RequestNormalizer; ADR-002.
 *
 * @api
 */
final class UnsupportedRequestException extends ValidationException implements GraphQLException
{
    public static function notAGraphQLRequest(): self
    {
        return new self(GqlCode::UnsupportedRequest, 'The request is not a PSR-7 server request carrying a parsed operation, or it sends a mutation without POST.');
    }
}
