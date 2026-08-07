<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeZone;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Snapshot;

/**
 * Fluent builder that emits parallel test channels for ES test bases:
 *
 *   - {@see stream()}    — HydratedStream (Snapshot + iterable<Event>) — the
 *                          wire shape consumed by {@see ProjectionTestCase::project}
 *                          and {@see AggregateTestCase::given}.
 *   - {@see envelopes()} — array<SyntheticEventEnvelope> with per-event
 *                          effective_at / recorded_at / aggregate_version,
 *                          for time / version assertions.
 *
 * Version semantics mirror EventStore::append: events implementing
 * DoesNotIncrementAggregateVersion (corrections, internal, CRDT-body) reuse
 * the previous version; everything else bumps by 1, starting at 1 for the
 * first appended regular event (the snapshot, when set, seeds the counter).
 */
final class SyntheticEventStream
{
    /** @var list<array{event:Event, effectiveAt:?DateTimeImmutable, recordedAt:?DateTimeImmutable}> */
    private array $appends = [];

    private ?Snapshot $snapshot = null;

    private bool $built = false;

    /** @var list<SyntheticEventEnvelope> */
    private array $envelopes = [];

    private function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
    ) {}

    public static function for(string $aggregateType, string $aggregateId): self
    {
        return new self($aggregateType, $aggregateId);
    }

    public function append(
        Event $event,
        ?DateTimeImmutable $effectiveAt = null,
        ?DateTimeImmutable $recordedAt = null,
    ): self {
        $this->ensureMutable();

        $this->appends[] = [
            'event' => $event,
            'effectiveAt' => $effectiveAt,
            'recordedAt' => $recordedAt,
        ];

        return $this;
    }

    public function withSnapshot(?Snapshot $snapshot): self
    {
        $this->ensureMutable();

        $this->snapshot = $snapshot;

        return $this;
    }

    public function build(): self
    {
        if ($this->built) {
            return $this;
        }

        $now = Carbon::now()->toDateTimeImmutable()->setTimezone(new DateTimeZone('UTC'));
        $version = $this->snapshot?->atAggregateVersion ?? 0;

        foreach ($this->appends as $hop) {
            $event = $hop['event'];
            $bumps = ! ($event instanceof DoesNotIncrementAggregateVersion);
            if ($bumps) {
                $version++;
            }

            $this->envelopes[] = new SyntheticEventEnvelope(
                event: $event,
                effectiveAt: $hop['effectiveAt'] ?? $now,
                recordedAt: $hop['recordedAt'] ?? $now,
                version: $version,
            );
        }

        $this->built = true;

        return $this;
    }

    public function stream(): HydratedStream
    {
        $this->build();

        return new HydratedStream($this->snapshot, $this->events());
    }

    /**
     * @return list<Event>
     */
    public function events(): array
    {
        $this->build();

        return array_map(
            static fn (SyntheticEventEnvelope $envelope): Event => $envelope->event,
            $this->envelopes,
        );
    }

    /**
     * @return list<SyntheticEventEnvelope>
     */
    public function envelopes(): array
    {
        $this->build();

        return $this->envelopes;
    }

    private function ensureMutable(): void
    {
        if ($this->built) {
            throw new \LogicException('SyntheticEventStream is already built; create a new builder for additional events.');
        }
    }
}
