<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Testing\TestClock;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Throwable;

/**
 * DSL for "Given (events) / When (command) / Then (events)" aggregate
 * behavior tests. Mix into any Laravel-bootstrapped test (Foundation TC,
 * Orchestra TC) — the trait resolves EventStore + CommandBus from the
 * surrounding container.
 */
trait InteractsWithAggregate
{
    private ?string $aggregateScenarioId = null;
    private int $aggregateScenarioPriorRowCount = 0;
    private ?Throwable $aggregateScenarioCaught = null;
    private bool $aggregateScenarioDispatched = false;
    private ?TestClock $aggregateScenarioClock = null;

    /**
     * Subclass / using-class supplies the aggregate_type discriminator. Kept
     * abstract on the trait so consumers can't forget to set it.
     */
    abstract protected function aggregateType(): string;

    public function forAggregate(string $aggregateId): static
    {
        $this->aggregateScenarioId = $aggregateId;
        $this->aggregateScenarioPriorRowCount = 0;
        $this->aggregateScenarioCaught = null;
        $this->aggregateScenarioDispatched = false;

        return $this;
    }

    public function withAggregateClock(string|DateTimeImmutable $now): static
    {
        $this->aggregateScenarioClock?->release();
        $this->aggregateScenarioClock = TestClock::freeze($now);

        return $this;
    }

    /**
     * @param  iterable<Event>  $priorEvents
     */
    public function given(iterable $priorEvents): static
    {
        $store = $this->aggregateScenarioStore();
        $type = $this->aggregateType();
        $id = $this->aggregateScenarioRequireId();

        foreach ($priorEvents as $event) {
            $store->append($event, $type, $id, expectedAggregateVersion: null, context: new AppendContext);
        }

        $this->aggregateScenarioPriorRowCount = $this->aggregateScenarioRowCount();

        return $this;
    }

    public function when(Command $command): static
    {
        $this->aggregateScenarioDispatched = true;
        try {
            $this->aggregateScenarioBus()->dispatch($command);
        } catch (Throwable $e) {
            $this->aggregateScenarioCaught = $e;
        }

        return $this;
    }

    /**
     * @param  iterable<Event>  $events
     */
    public function whenAppending(iterable $events): static
    {
        return $this->whenAppendingAtVersion(null, $events);
    }

    /**
     * @param  iterable<Event>  $events
     */
    public function whenAppendingAtVersion(?int $expectedAggregateVersion, iterable $events): static
    {
        $this->aggregateScenarioDispatched = true;
        $store = $this->aggregateScenarioStore();
        $type = $this->aggregateType();
        $id = $this->aggregateScenarioRequireId();

        try {
            foreach ($events as $event) {
                $store->append($event, $type, $id, $expectedAggregateVersion);
            }
        } catch (Throwable $e) {
            $this->aggregateScenarioCaught = $e;
        }

        return $this;
    }

    /**
     * @param  list<Event>  $expectedNewEvents
     */
    public function then(array $expectedNewEvents): void
    {
        $this->aggregateScenarioEnsureDispatched();

        if ($this->aggregateScenarioCaught !== null) {
            throw $this->aggregateScenarioCaught;
        }

        $allEvents = $this->aggregateScenarioLoadStream();
        $newEvents = array_slice($allEvents, $this->aggregateScenarioPriorRowCount);

        Assert::assertCount(
            count($expectedNewEvents),
            $newEvents,
            sprintf(
                'Expected %d new event(s) appended after when(), got %d. Actual classes: [%s]',
                count($expectedNewEvents),
                count($newEvents),
                implode(', ', array_map(static fn (Event $e): string => $e::class, $newEvents)),
            ),
        );

        foreach ($expectedNewEvents as $i => $expected) {
            $actual = $newEvents[$i];
            Assert::assertInstanceOf($expected::class, $actual, sprintf(
                'Event #%d class mismatch: expected %s, got %s',
                $i,
                $expected::class,
                $actual::class,
            ));
            Assert::assertSame(
                $this->aggregateScenarioNormalize($expected),
                $this->aggregateScenarioNormalize($actual),
                sprintf('Event #%d payload mismatch (class %s).', $i, $expected::class),
            );
        }
    }

    /**
     * @param  class-string<Throwable>  $exceptionClass
     */
    public function thenThrows(string $exceptionClass): void
    {
        $this->aggregateScenarioEnsureDispatched();

        if ($this->aggregateScenarioCaught === null) {
            throw new AssertionFailedError(sprintf(
                'Expected when() to throw %s, but no exception was caught.',
                $exceptionClass,
            ));
        }

        Assert::assertInstanceOf(
            $exceptionClass,
            $this->aggregateScenarioCaught,
            sprintf(
                'Expected exception of type %s, got %s with message: %s',
                $exceptionClass,
                $this->aggregateScenarioCaught::class,
                $this->aggregateScenarioCaught->getMessage(),
            ),
        );
    }

    protected function releaseAggregateScenarioClock(): void
    {
        $this->aggregateScenarioClock?->release();
        $this->aggregateScenarioClock = null;
    }

    /**
     * @return list<Event>
     */
    private function aggregateScenarioLoadStream(): array
    {
        $events = [];
        foreach ($this->aggregateScenarioStore()->loadStream($this->aggregateType(), $this->aggregateScenarioRequireId()) as $event) {
            $events[] = $event;
        }

        return $events;
    }

    private function aggregateScenarioRowCount(): int
    {
        return (int) DB::table(EventStore::TABLE)
            ->where('aggregate_type', $this->aggregateType())
            ->where('aggregate_id', $this->aggregateScenarioRequireId())
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function aggregateScenarioNormalize(Event $event): array
    {
        $vars = get_object_vars($event);
        unset($vars['eventId'], $vars['metadata']);

        return $vars;
    }

    private function aggregateScenarioRequireId(): string
    {
        if ($this->aggregateScenarioId === null) {
            throw new \LogicException('forAggregate(<id>) must be called before given()/when().');
        }

        return $this->aggregateScenarioId;
    }

    private function aggregateScenarioEnsureDispatched(): void
    {
        if (! $this->aggregateScenarioDispatched) {
            throw new \LogicException('then()/thenThrows() requires a prior when()/whenAppending() call.');
        }
    }

    private function aggregateScenarioStore(): EventStore
    {
        return app(EventStore::class);
    }

    private function aggregateScenarioBus(): CommandBus
    {
        return app(CommandBus::class);
    }
}
