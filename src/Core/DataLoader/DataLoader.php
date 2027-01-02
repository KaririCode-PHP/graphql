<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\DataLoader;

use Closure;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Exception\InvalidBatchResultException;
use KaririCode\GraphQL\Exception\InvalidSettingException;
use Throwable;

// ── DataLoader: DataLoader ───────────────────────────────────────────
// Batches the keys a level of fields asks for into one fetch.
// ─────────────────────────────────────────────────────────────────────

/**
 * Collects the keys requested through load() and fetches them together:
 * load() queues the key and returns a Deferred; the executor runs the
 * Deferred values after every field of the level has been resolved, and
 * the first one to run calls the batch function once with every queued
 * key (in chunks of `maxBatchSize`). The batch function returns an array
 * keyed by the requested keys; a missing key loads null and a Throwable
 * value fails that key alone. Results and failures are cached until
 * clear() or clearAll(), so a key is fetched once per loader. Keys follow
 * PHP array keys: "1" and 1 are the same key.
 *
 * Preconditions: `maxBatchSize` is at least 1 (InvalidSettingException
 * otherwise); create loaders per request, so one user's data never
 * serves another's.
 *
 * Thread-safety: caches per instance; one instance per request.
 *
 * Side effects: calls the batch function.
 *
 * Example:
 *
 * ```php
 * use KaririCode\GraphQL\Core\DataLoader\DataLoader;
 *
 * $batches = [];
 * $customers = new DataLoader(static function (array $ids) use (&$batches): array {
 *     $batches[] = $ids;
 *     return array_combine($ids, array_map(static fn (int $id): string => "Customer {$id}", $ids));
 * });
 *
 * $first = $customers->load(7);
 * $second = $customers->load(9);
 * $customers->load(7);
 *
 * assert($first->run() === 'Customer 7' && $second->run() === 'Customer 9');
 * assert($batches === [[7, 9]]);   // one fetch for every queued key
 * ```
 *
 * References: ADR-006; the DataLoader pattern (graphql/dataloader).
 *
 * @api
 */
final class DataLoader
{
    /** @var array<array-key, mixed> */
    private array $values = [];

    /** @var array<array-key, Throwable> */
    private array $failures = [];

    /** @var array<array-key, true> */
    private array $queued = [];

    /** @var positive-int */
    private readonly int $maxBatchSize;

    /** @param Closure(list<array-key>): mixed $batch returns array<key, value> for the keys given */
    public function __construct(
        private readonly Closure $batch,
        int $maxBatchSize = 100,
    ) {
        if ($maxBatchSize < 1) {
            throw InvalidSettingException::maxBatchSizeBelowOne($maxBatchSize);
        }

        $this->maxBatchSize = $maxBatchSize;
    }

    public function load(int|string $key): Deferred
    {
        $this->enqueue($key);

        return new Deferred(fn(): mixed => $this->settle($key));
    }

    /** @param list<int|string> $keys */
    public function loadMany(array $keys): Deferred
    {
        foreach ($keys as $key) {
            $this->enqueue($key);
        }

        return new Deferred(fn(): array => array_map($this->settle(...), $keys));
    }

    /** Caches a value without fetching it; a key already known keeps its value. */
    public function prime(int|string $key, mixed $value): void
    {
        if (!$this->isKnown($key)) {
            $this->values[$key] = $value;
            unset($this->queued[$key]);
        }
    }

    public function clear(int|string $key): void
    {
        unset($this->values[$key], $this->failures[$key]);
    }

    public function clearAll(): void
    {
        $this->values = [];
        $this->failures = [];
    }

    /** Fetches every queued key now; the executor's Deferred values do it on their own. */
    public function dispatch(): void
    {
        $keys = array_keys($this->queued);
        $this->queued = [];

        foreach (array_chunk($keys, $this->maxBatchSize) as $chunk) {
            $this->fetch($chunk);
        }
    }

    /** Keys waiting for the next batch. */
    public function pending(): int
    {
        return count($this->queued);
    }

    private function enqueue(int|string $key): void
    {
        if (!$this->isKnown($key)) {
            $this->queued[$key] = true;
        }
    }

    private function isKnown(int|string $key): bool
    {
        return array_key_exists($key, $this->values) || array_key_exists($key, $this->failures);
    }

    /** @param list<array-key> $keys */
    private function fetch(array $keys): void
    {
        try {
            /** @var mixed $results Psalm reports a mixed assignment without it; a batch function may return anything, checked below (E-077). */
            $results = ($this->batch)($keys);
        } catch (Throwable $error) {
            $this->fail($keys, $error);

            return;
        }

        if (is_array($results)) {
            $this->store($keys, $results);

            return;
        }

        $this->fail($keys, InvalidBatchResultException::notAnArray(get_debug_type($results)));
    }

    /**
     * @param list<array-key> $keys
     * @param array<array-key, mixed> $results
     */
    private function store(array $keys, array $results): void
    {
        foreach ($keys as $key) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a batch result maps keys to any values (E-077). */
            $value = $results[$key] ?? null;

            if ($value instanceof Throwable) {
                $this->failures[$key] = $value;
            } else {
                $this->values[$key] = $value;
            }
        }
    }

    /** @param list<array-key> $keys */
    private function fail(array $keys, Throwable $error): void
    {
        foreach ($keys as $key) {
            $this->failures[$key] = $error;
        }
    }

    private function settle(int|string $key): mixed
    {
        // clear() may have removed since load() what the key had then
        $this->enqueue($key);

        if (array_key_exists($key, $this->queued)) {
            $this->dispatch();
        }

        if (array_key_exists($key, $this->failures)) {
            throw $this->failures[$key];
        }

        return $this->values[$key] ?? null;
    }
}
