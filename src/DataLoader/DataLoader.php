<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\DataLoader;

/**
 * Batch data loader for solving N+1 queries (DataLoader pattern).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition): collects individual load
 * requests during execution, then dispatches a single batch load.
 *
 * Spec V4.0: final class.
 *
 * The DataLoader accumulates keys during field resolution and
 * dispatches a single batch load via the user-supplied batch function.
 * Results are cached per-request to avoid redundant loads.
 *
 * @see https://github.com/graphql/dataloader
 */
final class DataLoader
{
    /** @var array<string|int, mixed> Per-request cache */
    private array $cache = [];

    /** @var list<string|int> Pending keys */
    private array $pending = [];

    /**
     * @param callable(list<string|int>): array<string|int, mixed> $batchFn
     */
    public function __construct(
        private readonly mixed $batchFn,
    ) {
    }

    /**
     * Queue a key for batch loading.
     */
    public function load(string|int $key): void
    {
        if (!isset($this->cache[$key]) && !in_array($key, $this->pending, true)) {
            $this->pending[] = $key;
        }
    }

    /**
     * Dispatch pending keys through the batch function.
     */
    public function dispatch(): void
    {
        if ($this->pending === []) {
            return;
        }

        $keys = $this->pending;
        $this->pending = [];

        $results = ($this->batchFn)($keys);

        foreach ($keys as $key) {
            $this->cache[$key] = $results[$key] ?? null;
        }
    }

    /**
     * Retrieve a previously loaded value.
     */
    public function get(string|int $key): mixed
    {
        return $this->cache[$key] ?? null;
    }

    public function has(string|int $key): bool
    {
        return array_key_exists($key, $this->cache);
    }

    /**
     * Load and immediately dispatch (convenience for single keys).
     */
    public function loadAndGet(string|int $key): mixed
    {
        if (!$this->has($key)) {
            $this->load($key);
            $this->dispatch();
        }

        return $this->get($key);
    }

    public function clear(): void
    {
        $this->cache = [];
        $this->pending = [];
    }

    public function pendingCount(): int
    {
        return count($this->pending);
    }

    public function cachedCount(): int
    {
        return count($this->cache);
    }
}
