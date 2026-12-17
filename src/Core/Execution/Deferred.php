<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use Closure;

// ── Execution: Deferred ──────────────────────────────────────────────
// A field value computed later, after its siblings have asked theirs.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a resolver return its value later: the executor queues the thunk
 * and runs it only after every field already in flight has been
 * resolved, so the thunks of one level see all the keys that level
 * requested. That is how DataLoader turns N lookups into one batch. A
 * thunk may return a value, another Deferred, or throw.
 *
 * Preconditions: the thunk takes no arguments.
 *
 * Thread-safety: immutable value; the thunk runs once, within the
 * execution that received it.
 *
 * Side effects: the thunk's.
 *
 * Example:
 *
 *     static fn (array $post, array $args, Loaders $loaders): Deferred => $loaders->users->load($post['authorId']);
 *
 * References: ADR-006.
 *
 * @api
 */
final readonly class Deferred
{
    /** @param Closure(): mixed $thunk */
    public function __construct(
        private Closure $thunk,
    ) {}

    public function run(): mixed
    {
        return ($this->thunk)();
    }
}
