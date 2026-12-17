<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use Closure;
use SplQueue;

// ── Execution: Queue ─────────────────────────────────────────────────
// The jobs of one execution, first in, first out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Orders the work the executor postpones: Deferred thunks and the
 * continuations of Pending values. drain() runs jobs until none is left,
 * including jobs added while it runs. One queue per execution; nothing
 * is shared between executions.
 *
 * @internal
 *
 * Preconditions: jobs do not throw; Pending wraps every job it adds.
 *
 * Thread-safety: holds the jobs of one execution; never shared.
 *
 * Side effects: drain() runs the jobs.
 *
 * Example:
 *
 *     $queue->push(static function (): void { ... });
 *     $queue->drain();
 *
 * References: ADR-006.
 */
final class Queue
{
    /** @var SplQueue<Closure(): mixed> */
    private SplQueue $jobs;

    public function __construct()
    {
        $this->jobs = new SplQueue();
    }

    /** @param Closure(): mixed $job */
    public function push(Closure $job): void
    {
        $this->jobs->enqueue($job);
    }

    public function drain(): void
    {
        while (!$this->jobs->isEmpty()) {
            $job = $this->jobs->dequeue();
            $job();
        }
    }
}
