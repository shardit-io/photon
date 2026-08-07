<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Fluent Given/When/Then scenario over a single aggregate's correction chain.
 *
 * Drives appends through the live {@see EventStore} so that:
 *   - corrections preserve the aggregate_version (DoesNotIncrementAggregateVersion);
 *   - parallel-form corrections at the same expected_aggregate_version do not
 *     collide with ConcurrencyException — the optimistic check fires only
 *     when expected_aggregate_version is supplied AND the previously stored
 *     version disagrees, which corrections never advance;
 *   - latest-correction-wins is observable via aggregate replay
 *     (loadStream is ordered by aggregate_version, recorded_at, event_id).
 *
 * thenLatestCorrectionWins() replays the aggregate by instantiating the
 * caller-provided $aggregateClass and calling apply() over loadStream — the
 * same hydration path EventStore::loadStreamFromSnapshot's tail uses, so
 * "what the user-facing read model collapses to" is what this assertion
 * proves.
 */
final class CorrectionScenario
{
    private ?Throwable $caughtConcurrency = null;

    private bool $appendedAny = false;

    /**
     * @param  class-string<Aggregate>  $aggregateClass
     */
    public function __construct(
        private readonly EventStore $store,
        private readonly string $aggregateType,
        private readonly string $aggregateClass,
        private readonly string $aggregateId,
    ) {}

    public function whenCorrected(CorrectionEvent ...$corrections): self
    {
        foreach ($corrections as $correction) {
            $this->appendOne($correction, expectedAggregateVersion: null);
        }

        return $this;
    }

    /**
     * Append every supplied correction at the SAME expected_aggregate_version
     * (the version observed before any of the corrections were applied) — the
     * framework guarantee under test is that DoesNotIncrementAggregateVersion
     * events do NOT cause optimistic-version collisions when issued in
     * parallel from independent forms.
     */
    public function whenCorrectedInParallel(CorrectionEvent ...$corrections): self
    {
        $expected = $this->currentVersion();

        foreach ($corrections as $correction) {
            $this->appendOne($correction, expectedAggregateVersion: $expected);
        }

        return $this;
    }

    public function whenAppendingNonCorrection(Event $event, int $expectedAggregateVersion): self
    {
        $this->appendOne($event, $expectedAggregateVersion);

        return $this;
    }

    public function thenLatestCorrectionWins(string $field, mixed $expected): self
    {
        $aggregate = $this->replayAggregate();

        Assert::assertTrue(
            property_exists($aggregate, $field),
            sprintf('Aggregate %s exposes no public property "%s" to read latest-correction value from.', $this->aggregateClass, $field),
        );

        Assert::assertSame(
            $expected,
            $aggregate->{$field},
            sprintf('Latest correction for field "%s" did not win on aggregate replay.', $field),
        );

        return $this;
    }

    /**
     * @param  list<mixed>  $forbiddenValues
     */
    public function thenSupersededVersionsHidden(string $field, array $forbiddenValues): self
    {
        $aggregate = $this->replayAggregate();

        Assert::assertTrue(
            property_exists($aggregate, $field),
            sprintf('Aggregate %s exposes no public property "%s" to assert supersession against.', $this->aggregateClass, $field),
        );

        $actual = $aggregate->{$field};

        Assert::assertNotContains(
            $actual,
            $forbiddenValues,
            sprintf('Field "%s" still exposes a superseded value (%s).', $field, var_export($actual, true)),
        );

        return $this;
    }

    public function thenAppendHistoryContains(int $count): self
    {
        $events = iterator_to_array($this->store->loadStream($this->aggregateType, $this->aggregateId), false);

        Assert::assertCount(
            $count,
            $events,
            sprintf('Expected %d persisted events on the correction chain, observed %d.', $count, count($events)),
        );

        return $this;
    }

    public function assertNoConcurrencyExceptionRaised(): self
    {
        Assert::assertNull(
            $this->caughtConcurrency,
            $this->caughtConcurrency === null
                ? ''
                : sprintf(
                    'Expected no ConcurrencyException across parallel corrections, but caught: %s',
                    $this->caughtConcurrency->getMessage(),
                ),
        );

        return $this;
    }

    public function thenThrowsConcurrencyException(): self
    {
        if (! $this->appendedAny) {
            throw new \LogicException('thenThrowsConcurrencyException() requires a prior whenAppendingNonCorrection() call.');
        }

        Assert::assertInstanceOf(
            ConcurrencyException::class,
            $this->caughtConcurrency,
            sprintf(
                'Expected ConcurrencyException, got %s.',
                $this->caughtConcurrency === null
                    ? 'no exception'
                    : $this->caughtConcurrency::class.' ('.$this->caughtConcurrency->getMessage().')',
            ),
        );

        return $this;
    }

    /**
     * Direct read of the current persisted aggregate_version. Used by
     * whenCorrectedInParallel() to seed the SAME expected_aggregate_version
     * across every parallel append.
     */
    private function currentVersion(): int
    {
        $version = 0;
        foreach ($this->store->loadStream($this->aggregateType, $this->aggregateId) as $event) {
            // CorrectionEvents reuse the prior version; we just need the max
            // version stored — counted by walking the stream and bumping for
            // version-bearing events.
            if (! $event instanceof CorrectionEvent && ! $event instanceof DoesNotIncrementAggregateVersion) {
                $version++;
            }
        }

        return $version;
    }

    private function appendOne(Event $event, ?int $expectedAggregateVersion): void
    {
        $this->appendedAny = true;
        try {
            $this->store->append(
                $event,
                $this->aggregateType,
                $this->aggregateId,
                $expectedAggregateVersion,
                new AppendContext,
            );
        } catch (ConcurrencyException $e) {
            $this->caughtConcurrency = $e;
        }
    }

    private function replayAggregate(): Aggregate
    {
        /** @var Aggregate $aggregate */
        $aggregate = new $this->aggregateClass;

        foreach ($this->store->loadStream($this->aggregateType, $this->aggregateId) as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }
}
