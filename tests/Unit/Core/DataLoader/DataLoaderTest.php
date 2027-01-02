<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\DataLoader;

use KaririCode\GraphQL\Core\DataLoader\DataLoader;
use KaririCode\GraphQL\Exception\GqlCode;
use KaririCode\GraphQL\Exception\InvalidBatchResultException;
use KaririCode\GraphQL\Exception\InvalidSettingException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DataLoaderTest extends TestCase
{
    /** @var list<list<array-key>> */
    private array $batches = [];

    #[Test]
    public function keysLoadedBeforeTheFirstSettlementShareOneBatch(): void
    {
        $loader = $this->loader();
        $a = $loader->load(1);
        $b = $loader->load(2);
        $again = $loader->load(1);

        self::assertSame(2, $loader->pending());
        self::assertSame([], $this->batches);
        self::assertSame('user 2', $b->run());
        self::assertSame('user 1', $a->run());
        self::assertSame('user 1', $again->run());
        self::assertSame([[1, 2]], $this->batches);
        self::assertSame(0, $loader->pending());
    }

    #[Test]
    public function aDeferredReloadsAKeyClearedBeforeSettlement(): void
    {
        $loader = $this->loader();
        $loader->prime(1, 'old');
        $one = $loader->load(1);
        $loader->clear(1);
        self::assertSame('user 1', $one->run());

        $many = $loader->loadMany([1, 2]);
        $loader->dispatch();
        $loader->clearAll();
        self::assertSame(['user 1', 'user 2'], $many->run());
    }

    #[Test]
    public function loadedKeysComeFromTheCache(): void
    {
        $loader = $this->loader();
        $loader->load(1)->run();
        $cached = $loader->load(1);

        self::assertSame(0, $loader->pending());
        self::assertSame('user 1', $cached->run());
        self::assertSame([[1]], $this->batches);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLoaderNeverServesWhatAnotherOneHolds(): void
    {
        $ofOneRequest = new DataLoader(static fn(array $keys): array => array_fill_keys($keys, 'row of the first user'));
        $ofAnother = new DataLoader(static fn(): array => []);
        $ofOneRequest->load(1)->run();
        $ofOneRequest->prime(2, 'primed for the first user');

        self::assertNull($ofAnother->load(1)->run());
        self::assertNull($ofAnother->load(2)->run());
    }

    #[Test]
    public function batchesAreSplitByMaxBatchSize(): void
    {
        $loader = $this->loader(maxBatchSize: 2);
        $deferreds = array_map($loader->load(...), [1, 2, 3, 4, 5]);

        $deferreds[0]->run();

        self::assertSame([[1, 2], [3, 4], [5]], $this->batches);
        self::assertSame('user 5', $deferreds[4]->run());
    }

    #[Test]
    public function theDefaultBatchHoldsAHundredKeys(): void
    {
        $sizes = [];
        $loader = new DataLoader(static function (array $keys) use (&$sizes): array {
            $sizes[] = count($keys);

            return [];
        });

        $loader->loadMany(range(1, 201))->run();

        self::assertSame([100, 100, 1], $sizes);
    }

    #[Test]
    public function loadManyKeepsTheOrderOfItsKeys(): void
    {
        $loader = $this->loader();

        self::assertSame(['user 3', 'user 1', 'user 3'], $loader->loadMany([3, 1, 3])->run());
        self::assertSame([[3, 1]], $this->batches);
    }

    #[Test]
    public function aMissingKeyLoadsNull(): void
    {
        $loader = new DataLoader(static fn(array $keys): array => ['a' => 'A']);

        self::assertSame('A', $loader->load('a')->run());
        self::assertNull($loader->load('b')->run());
    }

    #[Test]
    public function aThrowableValueFailsThatKeyAlone(): void
    {
        $loader = new DataLoader(static fn(array $keys): array => [1 => 'one', 2 => new RuntimeException('two is gone')]);
        $one = $loader->load(1);
        $two = $loader->load(2);

        self::assertSame('one', $one->run());
        $this->expectExceptionMessage('two is gone');
        $two->run();
    }

    #[Test]
    public function aFailedBatchFailsEveryKeyItHeldUntilCleared(): void
    {
        $counter = new \ArrayObject();
        $loader = new DataLoader(static function (array $keys) use ($counter): array {
            $counter->append($keys);

            if ($counter->count() === 1) {
                throw new RuntimeException('database down');
            }

            return array_fill_keys($keys, 'ok');
        });
        $first = $loader->load(1);
        $second = $loader->load(2);

        foreach ([$first, $second, $loader->load(1)] as $deferred) {
            try {
                $deferred->run();
                self::fail('expected the batch failure');
            } catch (RuntimeException $error) {
                self::assertSame('database down', $error->getMessage());
            }
        }

        self::assertCount(1, $counter);
        $loader->clear(1);
        self::assertSame('ok', $loader->load(1)->run());
        self::assertCount(2, $counter);
    }

    #[Test]
    public function aBatchFunctionMustReturnAnArray(): void
    {
        $loader = new DataLoader(static fn(array $keys): string => 'nope');

        try {
            $loader->load(1)->run();
            self::fail('expected an InvalidBatchResultException');
        } catch (InvalidBatchResultException $error) {
            self::assertSame(GqlCode::InvalidBatchResult, $error->errorCode);
            self::assertStringContainsString('returned string', $error->getMessage());
            self::assertSame('string', $error->type);
        }
    }

    #[Test]
    public function primeCachesWithoutFetchingAndKeepsKnownValues(): void
    {
        $loader = $this->loader();
        $loader->prime(9, 'primed');
        $loader->load(1)->run();
        $loader->prime(1, 'too late');

        self::assertSame('primed', $loader->load(9)->run());
        self::assertSame('user 1', $loader->load(1)->run());
        self::assertSame([[1]], $this->batches);
    }

    #[Test]
    public function primingAQueuedKeyTakesItOutOfTheBatch(): void
    {
        $loader = $this->loader();
        $queued = $loader->load(4);
        $loader->load(5);
        $loader->prime(4, 'primed');

        self::assertSame(1, $loader->pending());
        self::assertSame('primed', $queued->run());
        self::assertSame([], $this->batches);
    }

    #[Test]
    public function clearingForcesAFreshFetch(): void
    {
        $loader = $this->loader();
        $loader->load(1)->run();
        $loader->load(2)->run();
        $loader->clear(1);
        $loader->load(1)->run();
        $loader->load(2)->run();
        $loader->clearAll();
        $loader->load(2)->run();

        self::assertSame([[1], [2], [1], [2]], $this->batches);
    }

    #[Test]
    public function dispatchFetchesWhatIsQueuedAndNothingElse(): void
    {
        $loader = $this->loader();
        $loader->dispatch();
        self::assertSame([], $this->batches);

        $loader->load(7);
        $loader->dispatch();
        self::assertSame([[7]], $this->batches);
        self::assertSame('user 7', $loader->load(7)->run());
        self::assertSame([[7]], $this->batches);
    }

    #[Test]
    public function numericStringKeysAreIntegerKeys(): void
    {
        $loader = $this->loader();
        $loader->load('1');

        self::assertSame('user 1', $loader->load(1)->run());
        self::assertSame([[1]], $this->batches);
    }

    #[Test]
    public function aBatchSizeBelowOneIsRejected(): void
    {
        $this->expectException(InvalidSettingException::class);
        $this->expectExceptionMessage('[GQL_2690] Invalid DataLoader setting: maxBatchSize must be at least 1.');

        $this->loader(maxBatchSize: 0);
    }

    #[Test]
    public function aBatchSizeOfOneFetchesKeyByKey(): void
    {
        $loader = $this->loader(maxBatchSize: 1);
        $loader->load(1);
        $loader->load(2)->run();

        self::assertSame([[1], [2]], $this->batches);
    }

    private function loader(int $maxBatchSize = 100): DataLoader
    {
        return new DataLoader(function (array $keys): array {
            $this->batches[] = $keys;
            $users = [];

            foreach ($keys as $key) {
                $users[$key] = 'user ' . $key;
            }

            return $users;
        }, $maxBatchSize);
    }
}
