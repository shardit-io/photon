<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;

final class StaleDraftDetector
{
    private const LOCK_TABLE = 'photon_draft_aggregate_locks';

    public function __construct(
        private readonly DraftAwareProjectionRegistry $registry,
        private readonly Container $container,
        private readonly EventStore $events,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @param  iterable<ReleasedAggregate>  $touchedAggregates
     */
    public function markReleaseImpact(string $releaseId, iterable $touchedAggregates): void
    {
        foreach ($touchedAggregates as $aggregate) {
            $registration = $this->registry->for($aggregate->aggregateType);

            if ($registration === null) {
                continue;
            }

            $this->acquireAggregateSerializationLock($aggregate->aggregateType, $aggregate->aggregateId);
            $projection = $this->draftProjection($registration, $aggregate->aggregateId, forUpdate: true);

            if ($projection === null || ! $this->hasActiveDraft($registration, $projection)) {
                continue;
            }

            $staleColumn = $registration->draftFields['stale_since'] ?? 'draft_stale_since';

            if ($projection->{$staleColumn} !== null) {
                continue;
            }

            $releasedChangedPaths = $this->releasedChangedPaths($registration, $aggregate->aggregateId, $releaseId);

            if ($registration->mergeSurfaceProvider !== null && $releasedChangedPaths === []) {
                continue;
            }

            $expectedVersion = $this->currentAggregateVersion($aggregate->aggregateType, $aggregate->aggregateId);

            if ($this->hasStaleMarkerAtVersion($aggregate->aggregateType, $aggregate->aggregateId, $expectedVersion)) {
                continue;
            }

            $this->events->append(
                new DraftMarkedStale(
                    aggregateId: $aggregate->aggregateId,
                    releaseId: $releaseId,
                    staleSince: now('UTC')->toIso8601String(),
                    releasedChangedPaths: $releasedChangedPaths,
                ),
                $aggregate->aggregateType,
                $aggregate->aggregateId,
                $expectedVersion,
            );
        }
    }

    public function resolve(string $aggregateType, string $aggregateId, ?string $releaseId = null): StaleDraftResolution
    {
        $registration = $this->registry->for($aggregateType);

        if ($registration === null || $registration->mergeSurfaceProvider === null) {
            return StaleDraftResolution::ignored($aggregateType, $aggregateId, $releaseId);
        }

        $projection = $this->draftProjection($registration, $aggregateId);

        if ($projection === null || ! $this->hasActiveDraft($registration, $projection)) {
            return StaleDraftResolution::ignored($aggregateType, $aggregateId, $releaseId);
        }

        $staleColumn = $registration->draftFields['stale_since'] ?? 'draft_stale_since';

        if ($projection->{$staleColumn} === null) {
            return StaleDraftResolution::ignored($aggregateType, $aggregateId, $releaseId);
        }

        $provider = $this->mergeProvider($registration->mergeSurfaceProvider);
        $surface = $provider->surface($aggregateId, $releaseId);

        if ($surface === null || $surface->releasedChangedPaths === []) {
            return StaleDraftResolution::ignored($aggregateType, $aggregateId, $releaseId);
        }

        $overlap = array_values(array_intersect($surface->draftChangedPaths, $surface->releasedChangedPaths));
        $mode = $registration->draftLockOnReleaseConflict
            ? StaleDraftResolution::MODE_MANUAL_REBASE_REQUIRED
            : ($overlap === []
                ? StaleDraftResolution::MODE_AUTO_REBASE
                : StaleDraftResolution::MODE_MERGE_REQUIRED);

        return new StaleDraftResolution(
            mode: $mode,
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            releaseId: $releaseId,
            surface: $surface,
            draftChangedPaths: $surface->draftChangedPaths,
            releasedChangedPaths: $surface->releasedChangedPaths,
            strictMode: $registration->draftLockOnReleaseConflict,
        );
    }

    /**
     * @param  class-string<DraftMergeSurfaceProvider>  $providerClass
     */
    private function mergeProvider(string $providerClass): DraftMergeSurfaceProvider
    {
        $provider = $this->container->make($providerClass);

        if (! $provider instanceof DraftMergeSurfaceProvider) {
            throw new \LogicException(sprintf(
                'Merge surface provider [%s] must implement [%s].',
                $providerClass,
                DraftMergeSurfaceProvider::class,
            ));
        }

        return $provider;
    }

    private function currentAggregateVersion(string $aggregateType, string $aggregateId): int
    {
        $version = $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('release_id')
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('aggregate_version');

        return is_numeric($version) ? max(0, (int) $version) : 0;
    }

    private function hasStaleMarkerAtVersion(string $aggregateType, string $aggregateId, int $aggregateVersion): bool
    {
        return $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('event_type', DraftMarkedStale::class)
            ->where('aggregate_version', $aggregateVersion)
            ->exists();
    }

    private function draftProjection(
        DraftAwareProjectionRegistration $registration,
        string $aggregateId,
        bool $forUpdate = false,
    ): ?object {
        $query = $this->projectionQuery($registration)
            ->where($registration->primaryKey, $aggregateId);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function acquireAggregateSerializationLock(string $aggregateType, string $aggregateId): void
    {
        if ($this->connection()->transactionLevel() === 0) {
            throw new \LogicException('StaleDraftDetector::markReleaseImpact must be invoked inside a DB transaction.');
        }

        $timestamp = now('UTC')->format('Y-m-d H:i:s.u');

        $this->connection()->insert(
            <<<'SQL'
                INSERT INTO photon_draft_aggregate_locks (aggregate_type, aggregate_id, created_at, updated_at)
                VALUES (?, ?, ?, ?)
                ON CONFLICT (aggregate_type, aggregate_id) DO NOTHING
            SQL,
            [$aggregateType, $aggregateId, $timestamp, $timestamp],
        );

        $this->connection()->table(self::LOCK_TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->lockForUpdate()
            ->first();
    }

    private function hasActiveDraft(DraftAwareProjectionRegistration $registration, object $projection): bool
    {
        $payloadColumn = $registration->draftFields['payload'] ?? 'draft_payload';
        $baseEventIdColumn = $registration->draftFields['base_event_id'] ?? 'draft_base_event_id';

        return $projection->{$payloadColumn} !== null
            && is_string($projection->{$baseEventIdColumn} ?? null)
            && $projection->{$baseEventIdColumn} !== '';
    }

    /**
     * @return list<string>
     */
    private function releasedChangedPaths(
        DraftAwareProjectionRegistration $registration,
        string $aggregateId,
        string $releaseId,
    ): array {
        if ($registration->mergeSurfaceProvider === null) {
            return [];
        }

        $surface = $this->mergeProvider($registration->mergeSurfaceProvider)->surface($aggregateId, $releaseId);

        if ($surface === null) {
            return [];
        }

        return $surface->releasedChangedPaths;
    }

    private function projectionQuery(DraftAwareProjectionRegistration $registration): Builder
    {
        return $this->connection()->table($registration->table);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
