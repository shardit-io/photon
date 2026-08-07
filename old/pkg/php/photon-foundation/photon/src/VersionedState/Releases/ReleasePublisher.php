<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use DateTimeImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;

final class ReleasePublisher
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly DraftAwareProjectionRegistry $registry,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly DependencyGate $dependencies,
        private readonly ReleaseMutationGuard $guard,
        private readonly Container $container,
    ) {}

    public function publish(
        string $releaseId,
        ?int $expectedAggregateVersion = null,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifest {
        return $this->connection()->transaction(function () use ($releaseId, $expectedAggregateVersion, $publishedAt): ReleasePublishManifest {
            $actor = ScheduledReleaseExecutionScope::actor() ?? $this->guard->authorize();
            $actualReleaseVersion = $this->events->lockAndReadVersion(Release::TYPE, $releaseId);

            if ($expectedAggregateVersion !== null && $expectedAggregateVersion !== $actualReleaseVersion) {
                throw ConcurrencyException::between(
                    Release::TYPE,
                    $releaseId,
                    $expectedAggregateVersion,
                    $actualReleaseVersion,
                );
            }

            $release = Release::reconstitute($this->events->loadStream(Release::TYPE, $releaseId));

            if (! $release->exists()) {
                throw new \LogicException(sprintf('Cannot publish missing release [%s].', $releaseId));
            }

            if ($release->status() === Release::STATUS_CANCELLED) {
                throw new \LogicException(sprintf('Cannot publish cancelled release [%s].', $releaseId));
            }

            if ($release->status() === Release::STATUS_PUBLISHED) {
                throw new \LogicException(sprintf('Release [%s] is already published.', $releaseId));
            }

            $this->dependencies->assertPublishable($release);

            $entries = [];
            $touchedAggregates = $this->touchedAggregates($releaseId);

            foreach ($touchedAggregates as $aggregate) {
                $registration = $this->registry->for($aggregate->aggregateType);

                if ($registration === null || $registration->releasePublishDriver === null) {
                    throw new \LogicException(sprintf(
                        'Aggregate [%s:%s] cannot be published because [%s] has no release publish driver.',
                        $aggregate->aggregateType,
                        $aggregate->aggregateId,
                        $aggregate->aggregateType,
                    ));
                }

                $driver = $this->container->make($registration->releasePublishDriver);

                if (! $driver instanceof ReleasePublishDriver) {
                    throw new \LogicException(sprintf(
                        'Release publish driver [%s] must implement [%s].',
                        $registration->releasePublishDriver,
                        ReleasePublishDriver::class,
                    ));
                }

                $releaseVersion = $this->releaseVersions->lockAndReadVersion(
                    $releaseId,
                    $aggregate->aggregateType,
                    $aggregate->aggregateId,
                );

                $entries[] = $driver->publish(
                    releaseId: $releaseId,
                    aggregate: $aggregate,
                    releaseVersion: $releaseVersion,
                    publishedAt: $publishedAt,
                );
            }

            $manifest = new ReleasePublishManifest($entries);

            $this->staleDrafts->markReleaseImpact($releaseId, $touchedAggregates);

            $this->events->append(
                $this->guard->stampActor($release->publish($manifest, $publishedAt), $actor),
                Release::TYPE,
                $releaseId,
                $actualReleaseVersion,
            );

            return $manifest;
        });
    }

    /**
     * @return list<ReleasedAggregate>
     */
    private function touchedAggregates(string $releaseId): array
    {
        $rows = $this->connection()->table(EventStore::TABLE)
            ->select(['aggregate_type', 'aggregate_id'])
            ->where('release_id', $releaseId)
            ->where('aggregate_type', '!=', Release::TYPE)
            ->whereNotNull('aggregate_type')
            ->whereNotNull('aggregate_id')
            ->distinct()
            ->orderBy('aggregate_type')
            ->orderBy('aggregate_id')
            ->get();

        $removed = $this->removedAggregates($releaseId);

        $aggregates = [];

        foreach ($rows as $row) {
            $aggregateType = (string) ($row->aggregate_type ?? '');
            $aggregateId = (string) ($row->aggregate_id ?? '');

            if ($aggregateType === '' || $aggregateId === '') {
                continue;
            }

            // A2 remove-from-release — an aggregate whose LATEST release-scoped event
            // is an AggregateRemovedFromRelease tombstone has been detached: it must
            // not publish even though its staged events still carry this release_id.
            // Re-adding out-orders the tombstone, so it reappears here automatically.
            if (isset($removed[$aggregateType."\0".$aggregateId])) {
                continue;
            }

            $aggregates[] = ReleasedAggregate::from($aggregateType, $aggregateId);
        }

        return $aggregates;
    }

    /**
     * Aggregates whose LATEST release-scoped event (by append_order) is an
     * AggregateRemovedFromRelease tombstone — i.e. removed from the release.
     *
     * @return array<string, true> keyed by "{aggregateType}\0{aggregateId}"
     */
    private function removedAggregates(string $releaseId): array
    {
        $table = EventStore::TABLE;

        $rows = $this->connection()->table($table.' as e')
            ->select(['e.aggregate_type', 'e.aggregate_id'])
            ->where('e.release_id', $releaseId)
            ->where('e.event_type', AggregateRemovedFromRelease::class)
            ->whereRaw(
                'e.append_order = (select max(e2.append_order) from '.$table.' as e2'
                .' where e2.release_id = e.release_id'
                .' and e2.aggregate_type = e.aggregate_type'
                .' and e2.aggregate_id = e.aggregate_id)'
            )
            ->get();

        $removed = [];

        foreach ($rows as $row) {
            $aggregateType = (string) ($row->aggregate_type ?? '');
            $aggregateId = (string) ($row->aggregate_id ?? '');

            if ($aggregateType === '' || $aggregateId === '') {
                continue;
            }

            $removed[$aggregateType."\0".$aggregateId] = true;
        }

        return $removed;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
