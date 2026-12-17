<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Tests\Unit\Core\Execution;

use KaririCode\GraphQL\Core\Execution\Pending;
use KaririCode\GraphQL\Core\Execution\Queue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class PendingTest extends TestCase
{
    private Queue $queue;

    protected function setUp(): void
    {
        $this->queue = new Queue();
    }

    #[Test]
    public function reactionsRunOnlyWhenTheQueueDrains(): void
    {
        $pending = new Pending($this->queue);
        $seen = new \ArrayObject();
        $next = $pending->then(static function (mixed $value) use ($seen): mixed {
            $seen->append($value);

            return is_int($value) ? $value * 2 : null;
        });

        $pending->resolve(21);
        self::assertSame([], $seen->getArrayCopy());
        self::assertTrue($pending->isSettled());
        self::assertFalse($next->isSettled());

        $this->queue->drain();
        self::assertSame([21], $seen->getArrayCopy());
        self::assertSame(42, $next->outcome());
    }

    #[Test]
    public function aReactionRegisteredAfterSettlingStillRuns(): void
    {
        $pending = new Pending($this->queue);
        $pending->resolve('done');
        $next = $pending->then(static fn(mixed $value): mixed => [$value]);

        $this->queue->drain();

        self::assertSame(['done'], $next->outcome());
    }

    #[Test]
    public function aRejectionSkipsFulfilmentHandlersUntilOneHandlesIt(): void
    {
        $pending = new Pending($this->queue);
        $error = new RuntimeException('no');
        $handled = $pending
            ->then(static fn(): mixed => 'not called')
            ->then(null, static fn(Throwable $reason): mixed => 'handled ' . $reason->getMessage());

        $pending->reject($error);
        $this->queue->drain();

        self::assertSame('handled no', $handled->outcome());
    }

    #[Test]
    public function anUnhandledRejectionIsThrownByOutcome(): void
    {
        $pending = new Pending($this->queue);
        $chained = $pending->then(static fn(): mixed => 'not called');
        $pending->reject(new RuntimeException('lost'));
        $this->queue->drain();

        self::assertTrue($chained->isSettled());
        $this->expectExceptionMessage('lost');
        $chained->outcome();
    }

    #[Test]
    public function aThrowingHandlerRejectsTheNextPending(): void
    {
        $pending = new Pending($this->queue);
        $next = $pending->then(static fn(): never => throw new RuntimeException('handler failed'));
        $pending->resolve(1);
        $this->queue->drain();

        $this->expectExceptionMessage('handler failed');
        $next->outcome();
    }

    #[Test]
    public function resolvingWithAPendingAdoptsItsOutcome(): void
    {
        $outer = new Pending($this->queue);
        $inner = new Pending($this->queue);
        $rejecting = new Pending($this->queue);
        $innerFailure = new Pending($this->queue);

        $outer->resolve($inner);
        $rejecting->resolve($innerFailure);
        self::assertFalse($outer->isSettled());

        $inner->resolve('inner value');
        $innerFailure->reject(new RuntimeException('inner failure'));
        $this->queue->drain();

        self::assertSame('inner value', $outer->outcome());
        $this->expectExceptionMessage('inner failure');
        $rejecting->outcome();
    }

    #[Test]
    public function onlyTheFirstSettlementCounts(): void
    {
        $fulfilled = new Pending($this->queue);
        $fulfilled->resolve(1);
        $fulfilled->resolve(2);
        $fulfilled->reject(new RuntimeException('late'));

        $rejected = new Pending($this->queue);
        $rejected->reject(new RuntimeException('first'));
        $rejected->resolve('late');
        $rejected->reject(new RuntimeException('second'));

        self::assertSame(1, $fulfilled->outcome());
        $this->expectExceptionMessage('first');
        $rejected->outcome();
    }

    #[Test]
    public function aWaitingPendingHasNoOutcomeYet(): void
    {
        $pending = new Pending($this->queue);

        self::assertFalse($pending->isSettled());
        self::assertNull($pending->outcome());
    }

    #[Test]
    public function allWaitsForEveryPendingAndKeepsTheOrder(): void
    {
        $first = new Pending($this->queue);
        $second = new Pending($this->queue);
        $all = Pending::all($this->queue, ['a' => $first, 'b' => 'plain', 'c' => $second]);

        $second->resolve('C');
        $this->queue->drain();
        self::assertFalse($all->isSettled());

        $first->resolve('A');
        $this->queue->drain();
        self::assertSame(['a' => 'A', 'b' => 'plain', 'c' => 'C'], $all->outcome());
    }

    #[Test]
    public function allOfPlainValuesSettlesAtOnce(): void
    {
        $all = Pending::all($this->queue, [1, 2]);

        self::assertTrue($all->isSettled());
        self::assertSame([1, 2], $all->outcome());
    }

    #[Test]
    public function allRejectsWithTheFirstRejection(): void
    {
        $first = new Pending($this->queue);
        $second = new Pending($this->queue);
        $all = Pending::all($this->queue, [$first, $second]);

        $second->reject(new RuntimeException('second failed'));
        $first->resolve('fine');
        $this->queue->drain();

        $this->expectExceptionMessage('second failed');
        $all->outcome();
    }

    #[Test]
    public function theQueueRunsJobsAddedWhileDraining(): void
    {
        $order = [];
        $queue = $this->queue;
        $queue->push(static function () use ($queue, &$order): mixed {
            $order[] = 'first';
            $queue->push(static function () use (&$order): mixed {
                $order[] = 'added';

                return null;
            });

            return null;
        });
        $queue->push(static function () use (&$order): mixed {
            $order[] = 'second';

            return null;
        });

        $queue->drain();

        self::assertSame(['first', 'second', 'added'], $order);
    }
}
