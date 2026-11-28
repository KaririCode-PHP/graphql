<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\DataLoader;

use KaririCode\GraphQL\DataLoader\DataLoader;
use PHPUnit\Framework\TestCase;

final class DataLoaderTest extends TestCase
{
    public function testBatchLoad(): void
    {
        $batchCalls = 0;
        $loader = new DataLoader(function (array $keys) use (&$batchCalls) {
            $batchCalls++;
            $result = [];
            foreach ($keys as $key) {
                $result[$key] = "value-{$key}";
            }
            return $result;
        });

        $loader->load(1);
        $loader->load(2);
        $loader->load(3);
        $this->assertSame(3, $loader->pendingCount());

        $loader->dispatch();
        $this->assertSame(1, $batchCalls);
        $this->assertSame(0, $loader->pendingCount());
        $this->assertSame(3, $loader->cachedCount());
        $this->assertSame('value-1', $loader->get(1));
        $this->assertSame('value-2', $loader->get(2));
    }

    public function testCachedValuesNotReloaded(): void
    {
        $calls = 0;
        $loader = new DataLoader(function (array $keys) use (&$calls) {
            $calls++;
            return array_combine($keys, $keys);
        });

        $loader->load(1);
        $loader->dispatch();
        $loader->load(1);
        $loader->dispatch();

        $this->assertSame(1, $calls);
    }

    public function testLoadAndGet(): void
    {
        $loader = new DataLoader(fn (array $keys) => array_combine($keys, array_map(
            fn ($k) => $k * 2,
            $keys,
        )));

        $this->assertSame(10, $loader->loadAndGet(5));
        $this->assertTrue($loader->has(5));
    }

    public function testClear(): void
    {
        $loader = new DataLoader(fn (array $keys) => array_combine($keys, $keys));
        $loader->loadAndGet(1);
        $this->assertSame(1, $loader->cachedCount());

        $loader->clear();
        $this->assertSame(0, $loader->cachedCount());
        $this->assertSame(0, $loader->pendingCount());
    }

    public function testEmptyDispatch(): void
    {
        $calls = 0;
        $loader = new DataLoader(function () use (&$calls) {
            $calls++;
            return [];
        });

        $loader->dispatch();
        $this->assertSame(0, $calls);
    }
}
