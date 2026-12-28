<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Exception;

use KaririCode\GraphQL\Contract\ClientSafe;

// ── Exception: CoercionException ─────────────────────────────────────
// A value its GraphQL type cannot represent (codes 2640–2642).
// ─────────────────────────────────────────────────────────────────────

/**
 * Groups the failures of value coercion: an input value of a request that
 * its type refuses (InvalidInputValueException, GQL_2640, a Validation
 * failure), a value a resolver returned that its type cannot represent
 * (InvalidOutputValueException, GQL_2641) and a null where the field is
 * non-null (NullForNonNullFieldException, GQL_2642), both Configuration
 * failures. Each one is ClientSafe: the response error carries its client
 * message, worded as graphql-js words it.
 *
 * Since 6.0.0 it is an interface: each failure is its own final class
 * (ADR-009), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Contract\ClientSafe;
 * use KaririCode\GraphQL\Core\Type\Scalars;
 * use KaririCode\GraphQL\Exception\CoercionException;
 *
 * try {
 *     Scalars::int()->parseValue('many');
 * } catch (CoercionException $refused) {
 *     assert($refused instanceof ClientSafe);
 *     assert($refused->extensions() === ['code' => 'BAD_USER_INPUT']);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: GraphQL October 2021 §3.5 (scalars) and §6.4.3 (value
 * completion); KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-009.
 *
 * @api
 */
interface CoercionException extends GraphQLException, ClientSafe {}
