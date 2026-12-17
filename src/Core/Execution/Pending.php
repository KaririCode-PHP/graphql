<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use Closure;
use Throwable;

// ── Execution: Pending ───────────────────────────────────────────────
// A value of one execution that is not known yet.
// ─────────────────────────────────────────────────────────────────────

/**
 * Stands for a field value that waits on a Deferred, and composes like a
 * promise: then() registers what to do with the value or the failure and
 * returns the Pending of that result; resolving with another Pending
 * adopts it; all() waits for every Pending in a map. Reactions run as
 * jobs of the execution's Queue, never on the caller's stack, so long
 * chains stay flat. Synchronous: nothing runs until the executor drains
 * the queue.
 *
 * @internal
 *
 * Preconditions: settled at most once; later calls are ignored.
 *
 * Thread-safety: belongs to one execution and its queue.
 *
 * Side effects: settling queues the reactions.
 *
 * Example:
 *
 *     $pending->then(static fn (mixed $value): mixed => $value * 2, static fn (Throwable $error): mixed => null);
 *
 * References: ADR-006.
 */
final class Pending
{
    private bool $settled = false;

    private mixed $value = null;

    private ?Throwable $reason = null;

    /** @var list<array{self, (Closure(mixed): mixed)|null, (Closure(Throwable): mixed)|null}> */
    private array $reactions = [];

    public function __construct(
        private readonly Queue $queue,
    ) {}

    /**
     * A Pending of the map once every Pending in it is fulfilled, each
     * replaced by its value; rejected with the first rejection.
     *
     * @param array<array-key, mixed> $values
     */
    public static function all(Queue $queue, array $values): self
    {
        $all = new self($queue);
        $waiting = 0;
        $settledValues = [];

        /** @var mixed $value */
        foreach ($values as $key => $value) {
            if (!$value instanceof self) {
                continue;
            }

            ++$waiting;
            $value->then(
                static function (mixed $settled) use ($key, $values, &$settledValues, &$waiting, $all): mixed {
                    $settledValues += [$key => $settled];

                    if (--$waiting === 0) {
                        $all->resolve(array_replace($values, $settledValues));
                    }

                    return null;
                },
                static function (Throwable $error) use ($all): mixed {
                    $all->reject($error);

                    return null;
                },
            );
        }

        if ($waiting === 0) {
            $all->resolve($values);
        }

        return $all;
    }

    public function resolve(mixed $value): void
    {
        if ($this->settled) {
            return;
        }

        if ($value instanceof self) {
            $value->then(
                function (mixed $settled): mixed {
                    $this->resolve($settled);

                    return null;
                },
                function (Throwable $error): mixed {
                    $this->reject($error);

                    return null;
                },
            );

            return;
        }

        $this->settled = true;
        $this->value = $value;
        $this->schedule();
    }

    public function reject(Throwable $reason): void
    {
        if ($this->settled) {
            return;
        }

        $this->settled = true;
        $this->reason = $reason;
        $this->schedule();
    }

    /**
     * @param (Closure(mixed): mixed)|null $onFulfilled
     * @param (Closure(Throwable): mixed)|null $onRejected
     */
    public function then(?Closure $onFulfilled, ?Closure $onRejected = null): self
    {
        $next = new self($this->queue);
        $this->reactions[] = [$next, $onFulfilled, $onRejected];

        if ($this->settled) {
            $this->schedule();
        }

        return $next;
    }

    public function isSettled(): bool
    {
        return $this->settled;
    }

    /** The value once fulfilled; the reason is thrown once rejected; null while waiting. */
    public function outcome(): mixed
    {
        if ($this->reason !== null) {
            throw $this->reason;
        }

        return $this->value;
    }

    private function schedule(): void
    {
        $reactions = $this->reactions;
        $this->reactions = [];

        foreach ($reactions as [$next, $onFulfilled, $onRejected]) {
            $this->queue->push(fn(): mixed => $this->react(next: $next, onFulfilled: $onFulfilled, onRejected: $onRejected));
        }
    }

    /**
     * @param (Closure(mixed): mixed)|null $onFulfilled
     * @param (Closure(Throwable): mixed)|null $onRejected
     */
    private function react(self $next, ?Closure $onFulfilled, ?Closure $onRejected): null
    {
        try {
            if ($this->reason === null) {
                $next->resolve($onFulfilled === null ? $this->value : $onFulfilled($this->value));
            } elseif ($onRejected === null) {
                $next->reject($this->reason);
            } else {
                $next->resolve($onRejected($this->reason));
            }
        } catch (Throwable $error) {
            $next->reject($error);
        }

        return null;
    }
}
