<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Support;

use DomainException;
use KaririCode\GraphQL\Contract\ClientSafe;

// ── Support: NotFound ────────────────────────────────────────────────
// An application exception a resolver may show to the client.
// ─────────────────────────────────────────────────────────────────────

/** A ClientSafe exception, as an application would write one. */
final class NotFound extends DomainException implements ClientSafe
{
    public function clientMessage(): string
    {
        return 'Post not found.';
    }

    public function extensions(): array
    {
        return ['code' => 'NOT_FOUND'];
    }
}
