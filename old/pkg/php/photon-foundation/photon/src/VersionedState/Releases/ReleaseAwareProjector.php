<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;

final class ReleaseAwareProjector extends Projector
{
    public function __construct(
        private readonly DraftAwareProjectionRegistry $registry,
        private readonly ProjectorContext $projectorContext,
        private readonly ConnectionInterface $db,
        private readonly Container $container,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
    ) {}

    public function shouldProject(Event $event, ProjectorDispatchContext $context): bool
    {
        return $context->releaseId !== null
            || $event instanceof ReleaseCancelled
            || $event instanceof ReleasePublished;
    }

    public function on(Event $event): void
    {
        $context = $this->projectorContext->currentDispatch();

        if ($context?->releaseId !== null) {
            $definition = $this->registry->releasePreviewFor($context->aggregateType);

            if ($definition === null) {
                throw UnsupportedReleaseProjectionException::forAggregateType($context->aggregateType);
            }

            $driver = $this->container->make($definition->driverClass);

            if ($event instanceof AggregateRemovedFromRelease) {
                // A2 remove-from-release — the tombstone DETACHES this aggregate: clear
                // its cached preview (the driver re-points to a surviving release if the
                // aggregate is staged in another) and drop it from the release contents
                // list. The publisher already excludes it from publish. The release-scoped
                // version counter is KEPT (upserted below) so a later re-add appends past
                // the tombstone's own event row instead of colliding with it.
                $driver->cleanup($context->releaseId, $context->aggregateId);
                $this->connection()->table('release_contents')
                    ->where('release_id', $context->releaseId)
                    ->where('aggregate_type', $context->aggregateType)
                    ->where('aggregate_id', $context->aggregateId)
                    ->delete();
            } else {
                $driver->apply($event, $context);
            }

            $this->releaseVersions->upsertVersion(
                $context->releaseId,
                $context->aggregateType,
                $context->aggregateId,
                $context->aggregateVersion,
            );

            return;
        }

        parent::on($event);
    }

    protected function applyReleaseCancelled(ReleaseCancelled $event): void
    {
        $this->cleanupRelease($this->currentReleaseAggregateId());
    }

    protected function applyReleasePublished(ReleasePublished $event): void
    {
        $this->cleanupRelease($this->currentReleaseAggregateId());
    }

    private function cleanupRelease(string $releaseId): void
    {
        $rows = $this->connection()->table('release_contents')
            ->where('release_id', $releaseId)
            ->orderBy('aggregate_type')
            ->orderBy('aggregate_id')
            ->get(['aggregate_type', 'aggregate_id']);

        foreach ($rows as $row) {
            $definition = $this->registry->releasePreviewFor((string) $row->aggregate_type);

            if ($definition === null) {
                continue;
            }

            $this->container->make($definition->driverClass)->cleanup(
                $releaseId,
                (string) $row->aggregate_id,
            );
        }

        $this->releaseVersions->deleteRelease($releaseId);

        $this->connection()->table('release_contents')
            ->where('release_id', $releaseId)
            ->delete();
    }

    private function currentReleaseAggregateId(): string
    {
        return $this->projectorContext->currentDispatch()?->aggregateId
            ?? throw new \LogicException('ReleaseAwareProjector requires a dispatch context.');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
