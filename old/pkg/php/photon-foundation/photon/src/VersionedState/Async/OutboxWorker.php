<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;

final class OutboxWorker
{
    private readonly Metrics $metrics;

    private readonly string $connectionName;

    public function __construct(
        Connection $db,
        private readonly AsyncProjectorRegistry $projectors,
        private readonly StoredEventHydrator $storedEventHydrator,
        private readonly ProjectorContext $projectorContext,
        private readonly int $leaseSeconds = 30,
        private readonly int $retryDelaySeconds = 1,
        private readonly int $maxAttempts = 5,
        ?Metrics $metrics = null,
    ) {
        $this->connectionName = (string) $db->getName();
        $this->metrics = $metrics ?? new NullMetrics;
    }

    private function db(): Connection
    {
        return DB::connection($this->connectionName);
    }

    public function runOnce(int $limit = 100): int
    {
        return $this->runBatch(limit: $limit);
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     * @param  list<string>  $aggregateIds
     */
    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $projectors = array_values(array_unique($projectors));
        $aggregateIds = array_values(array_filter(
            array_unique($aggregateIds),
            static fn (string $value): bool => trim($value) !== '',
        ));
        $limit = max(1, $limit);

        $maxAppendOrder = $this->appendOrderForEvent($untilEventId);

        if ($maxAppendOrder === null) {
            return $this->runBatch(
                limit: $limit,
                projectors: $projectors,
                aggregateIds: $aggregateIds,
            );
        }

        $processed = 0;

        do {
            $batchProcessed = $this->runBatch(
                limit: $limit,
                projectors: $projectors,
                maxAppendOrder: $maxAppendOrder,
                aggregateIds: $aggregateIds,
            );
            $processed += $batchProcessed;

            if (! $this->hasPendingRows($projectors, $maxAppendOrder, $aggregateIds)) {
                break;
            }
        } while ($batchProcessed > 0);

        return $processed;
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     * @param  list<string>  $aggregateIds
     */
    public function nextDrainDelaySeconds(array $projectors = [], ?string $untilEventId = null, array $aggregateIds = []): ?int
    {
        return $this->nextPendingDelaySeconds(
            $projectors,
            $this->appendOrderForEvent($untilEventId),
            $aggregateIds,
        );
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     * @param  list<string>  $aggregateIds
     */
    private function runBatch(
        int $limit = 100,
        array $projectors = [],
        ?int $maxAppendOrder = null,
        array $aggregateIds = [],
    ): int {
        $processed = 0;
        $limit = max(1, $limit);

        while ($processed < $limit) {
            $claim = $this->claimNext($projectors, $maxAppendOrder, $aggregateIds);

            if ($claim === null) {
                break;
            }

            try {
                $this->processClaim($claim['id'], $claim['token']);
                $processed++;
            } catch (\Throwable $e) {
                $this->markFailure($claim['id'], $claim['token'], $e);
            }
        }

        return $processed;
    }

    /**
     * @return array{id:int, token:string}|null
     */
    private function claimNext(array $projectors = [], ?int $maxAppendOrder = null, array $aggregateIds = []): ?array
    {
        return $this->db()->transaction(function () use ($projectors, $maxAppendOrder, $aggregateIds): ?array {
            $now = $this->now();
            $query = $this->db()->table('event_outbox')
                ->whereNull('processed_at')
                ->where(function ($query) use ($now): void {
                    $query->whereNull('available_at')
                        ->orWhere('available_at', '<=', $this->formatTimestamp($now));
                })
                ->where(function ($query) use ($now): void {
                    $query->whereNull('lock_expires_at')
                        ->orWhere('lock_expires_at', '<=', $this->formatTimestamp($now));
                })
                ->orderBy('append_order');

            if ($projectors !== []) {
                $query->whereIn('projector', $projectors);
            }

            if ($aggregateIds !== []) {
                $query->whereIn('aggregate_id', $aggregateIds);
            }

            if ($maxAppendOrder !== null) {
                $query->where('append_order', '<=', $maxAppendOrder);
            }

            if ($this->db()->getDriverName() === 'pgsql') {
                $query->lock('for update skip locked');
            } else {
                $query->lockForUpdate();
            }

            $row = $query->first(['id']);

            if ($row === null) {
                return null;
            }

            $token = (string) Str::uuid7();
            $lockExpiresAt = $now->add(new DateInterval(sprintf('PT%dS', $this->leaseSeconds)));

            // @phpstan-ignore-next-line
            $this->db()->table('event_outbox')
                ->where('id', $row->id)
                ->update([
                    'claimed_at' => $this->formatTimestamp($now),
                    'lock_expires_at' => $this->formatTimestamp($lockExpiresAt),
                    'claim_token' => $token,
                    'updated_at' => $this->formatTimestamp($now),
                ]);

            return [
                'id' => (int) $row->id,
                'token' => $token,
            ];
        });
    }

    private function processClaim(int $id, string $token): void
    {
        $this->db()->transaction(function () use ($id, $token): void {
            $row = $this->db()->table('event_outbox')
                ->where('id', $id)
                ->where('claim_token', $token)
                ->lockForUpdate()
                ->first();

            if ($row === null || $row->processed_at !== null) {
                return;
            }

            $projector = $this->projectors->get((string) $row->projector);

            if ($projector === null) {
                throw new \RuntimeException(sprintf('Async projector [%s] is not registered.', $row->projector));
            }

            $eventRow = $this->db()->table('photon_events')
                ->where('append_order', $row->append_order)
                ->first([
                    'event_id',
                    'append_order',
                    'aggregate_type',
                    'aggregate_id',
                    'aggregate_version',
                    'event_type',
                    'schema_version',
                    'payload',
                    'metadata',
                    'parent_event_id',
                    'release_id',
                    'operation_id',
                    'correlation_id',
                    'effective_at',
                    'recorded_at',
                    'bumps_aggregate_version',
                ]);

            if ($eventRow === null) {
                throw new \RuntimeException(sprintf(
                    'Outbox row [%d] references missing event [%s].',
                    $id,
                    (string) $row->event_id,
                ));
            }

            $stored = StoredEventEnvelope::fromDatabaseRow($eventRow);
            $event = $this->storedEventHydrator->hydrate($stored);
            $dispatch = new ProjectorDispatchContext(
                releaseId: $stored->releaseId,
                aggregateType: $stored->aggregateType,
                aggregateId: $stored->aggregateId,
                aggregateVersion: $stored->aggregateVersion,
                recordedAt: $stored->recordedAt,
            );

            $this->projectorContext->dispatching($dispatch, function () use ($projector, $event): void {
                $projector->on($event);
            });

            $now = $this->now();
            // @phpstan-ignore-next-line
            $this->db()->table('event_outbox')
                ->where('id', $id)
                ->update([
                    'processed_at' => $this->formatTimestamp($now),
                    'dead_lettered_at' => null,
                    'claimed_at' => null,
                    'lock_expires_at' => null,
                    'claim_token' => null,
                    'last_error' => null,
                    'updated_at' => $this->formatTimestamp($now),
                ]);

            $lagSeconds = max(
                0.0,
                ((float) $now->format('U.u')) - ((float) $stored->recordedAt->setTimezone(new DateTimeZone('UTC'))->format('U.u')),
            );

            $this->metrics->histogram(MetricNames::PROJECTION_LAG, $lagSeconds, [
                'projector' => $projector::class,
            ]);
        });
    }

    private function markFailure(int $id, string $token, \Throwable $e): void
    {
        $this->db()->transaction(function () use ($id, $token, $e): void {
            $row = $this->db()->table('event_outbox')
                ->where('id', $id)
                ->where('claim_token', $token)
                ->lockForUpdate()
                ->first(['attempt_count']);

            if ($row === null) {
                return;
            }

            $attemptCount = ((int) $row->attempt_count) + 1;
            $now = $this->now();
            $incidentId = (string) Str::uuid7();
            $lastError = mb_substr(sprintf('%s [incident:%s]', $e::class, $incidentId), 0, 65535);
            $deadLettered = $attemptCount >= $this->maxAttempts();

            logger()->error('Photon async outbox delivery failed.', [
                'incident_id' => $incidentId,
                'outbox_id' => $id,
                'attempt_count' => $attemptCount,
                'dead_lettered' => $deadLettered,
                'exception_class' => $e::class,
                'exception_message' => $e->getMessage(),
            ]);

            if ($deadLettered) {
                // @phpstan-ignore-next-line
                $this->db()->table('event_outbox')
                    ->where('id', $id)
                    ->update([
                        'attempt_count' => $attemptCount,
                        'available_at' => null,
                        'claimed_at' => null,
                        'lock_expires_at' => null,
                        'claim_token' => null,
                        'processed_at' => $this->formatTimestamp($now),
                        'dead_lettered_at' => $this->formatTimestamp($now),
                        'last_error' => $lastError,
                        'updated_at' => $this->formatTimestamp($now),
                    ]);

                return;
            }

            $availableAt = $now->add(new DateInterval(sprintf('PT%dS', max(1, $this->retryDelaySeconds * $attemptCount))));

            // @phpstan-ignore-next-line
            $this->db()->table('event_outbox')
                ->where('id', $id)
                ->update([
                    'attempt_count' => $attemptCount,
                    'available_at' => $this->formatTimestamp($availableAt),
                    'claimed_at' => null,
                    'lock_expires_at' => null,
                    'claim_token' => null,
                    'dead_lettered_at' => null,
                    'last_error' => $lastError,
                    'updated_at' => $this->formatTimestamp($now),
                ]);
        });
    }

    private function maxAttempts(): int
    {
        return max(1, $this->maxAttempts);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function formatTimestamp(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function appendOrderForEvent(?string $eventId): ?int
    {
        $eventId = is_string($eventId) ? trim($eventId) : '';

        if ($eventId === '') {
            return null;
        }

        $appendOrder = $this->db()->table('photon_event_write_guards')
            ->where('event_id', $eventId)
            ->value('append_order');

        return is_numeric($appendOrder) ? (int) $appendOrder : null;
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     * @param  list<string>  $aggregateIds
     */
    private function hasPendingRows(array $projectors = [], ?int $maxAppendOrder = null, array $aggregateIds = []): bool
    {
        $query = $this->db()->table('event_outbox')
            ->whereNull('processed_at');

        if ($projectors !== []) {
            $query->whereIn('projector', $projectors);
        }

        if ($aggregateIds !== []) {
            $query->whereIn('aggregate_id', $aggregateIds);
        }

        if ($maxAppendOrder !== null) {
            $query->where('append_order', '<=', $maxAppendOrder);
        }

        return $query->exists();
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     * @param  list<string>  $aggregateIds
     */
    private function nextPendingDelaySeconds(array $projectors = [], ?int $maxAppendOrder = null, array $aggregateIds = []): ?int
    {
        if (! $this->hasPendingRows($projectors, $maxAppendOrder, $aggregateIds)) {
            return null;
        }

        $now = $this->now();
        $eligibleNow = $this->db()->table('event_outbox')
            ->whereNull('processed_at')
            ->when($projectors !== [], fn ($query) => $query->whereIn('projector', $projectors))
            ->when($aggregateIds !== [], fn ($query) => $query->whereIn('aggregate_id', $aggregateIds))
            ->when($maxAppendOrder !== null, fn ($query) => $query->where('append_order', '<=', $maxAppendOrder))
            ->where(function ($query) use ($now): void {
                $query->whereNull('available_at')
                    ->orWhere('available_at', '<=', $this->formatTimestamp($now));
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('lock_expires_at')
                    ->orWhere('lock_expires_at', '<=', $this->formatTimestamp($now));
            })
            ->exists();

        if ($eligibleNow) {
            return 0;
        }

        $rows = $this->db()->table('event_outbox')
            ->whereNull('processed_at')
            ->when($projectors !== [], fn ($query) => $query->whereIn('projector', $projectors))
            ->when($aggregateIds !== [], fn ($query) => $query->whereIn('aggregate_id', $aggregateIds))
            ->when($maxAppendOrder !== null, fn ($query) => $query->where('append_order', '<=', $maxAppendOrder))
            ->orderBy('append_order')
            ->limit(100)
            ->get(['available_at', 'lock_expires_at']);

        $nextEligibleAt = null;

        foreach ($rows as $row) {
            $candidates = [];

            if (is_string($row->available_at) && trim($row->available_at) !== '') {
                $candidates[] = new DateTimeImmutable($row->available_at, new DateTimeZone('UTC'));
            }

            if (is_string($row->lock_expires_at) && trim($row->lock_expires_at) !== '') {
                $candidates[] = new DateTimeImmutable($row->lock_expires_at, new DateTimeZone('UTC'));
            }

            $eligibleAt = $candidates === []
                ? $now
                : array_reduce(
                    $candidates,
                    static fn (?DateTimeImmutable $carry, DateTimeImmutable $candidate): DateTimeImmutable => $carry === null
                        || (float) $candidate->format('U.u') > (float) $carry->format('U.u')
                        ? $candidate
                        : $carry,
                );

            if ($nextEligibleAt === null || $eligibleAt < $nextEligibleAt) {
                $nextEligibleAt = $eligibleAt;
            }
        }

        if ($nextEligibleAt === null) {
            return 1;
        }

        return max(0, (int) ceil(((float) $nextEligibleAt->format('U.u')) - ((float) $now->format('U.u'))));
    }
}
