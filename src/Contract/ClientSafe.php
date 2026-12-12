<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Contract;

use Throwable;

// ── Contract: ClientSafe ─────────────────────────────────────────────
// An exception whose message may be sent to the client.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks an exception a resolver may throw to report a failure to the
 * client: the response error carries clientMessage() and extensions().
 * Every other exception becomes "Internal server error.", so a message
 * with internal detail (SQL, paths, class names) never leaves the
 * server; the executor's onError callback still receives it.
 *
 * Preconditions: clientMessage() and extensions() hold nothing secret.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     final class PostNotFound extends DomainException implements ClientSafe
 *     {
 *         public function clientMessage(): string { return 'Post not found.'; }
 *
 *         public function extensions(): array { return ['code' => 'NOT_FOUND']; }
 *     }
 *
 * References: OWASP ASVS 5.0 V16.5.1 (generic errors to the consumer);
 * GraphQL October 2021 §7.1.2 (errors); ADR-005.
 *
 * @api
 */
interface ClientSafe extends Throwable
{
    /** The message the response error carries. */
    public function clientMessage(): string;

    /** @return array<string, mixed> the "extensions" entry of the response error, such as a "code" */
    public function extensions(): array;
}
