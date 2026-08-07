<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\RemoveAggregateFromRelease;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseView;

/**
 * A2 remove-from-release — appends the removal tombstone (release-scoped) onto the
 * target aggregate's stream. Generic: works for any aggregate type with a preview
 * driver (the projector clears the preview by aggregate_type; the publisher excludes
 * the aggregate). Mirrors SaveDocumentDraftHandler::stageIntoRelease's release gate.
 */
final class RemoveAggregateFromReleaseHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ReleaseMutationGuard $guard,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
    ) {}

    public function handle(RemoveAggregateFromRelease $command): void
    {
        $actor = $this->guard->authorize();

        $release = ReleaseView::query()->find($command->releaseId);

        if (! $release instanceof ReleaseView) {
            abort(404, sprintf('Release [%s] not found.', $command->releaseId));
        }

        $status = (string) $release->getAttribute('status');

        if (in_array($status, [Release::STATUS_CANCELLED, Release::STATUS_PUBLISHED], true)) {
            abort(409, sprintf('Release [%s] is %s and cannot be modified.', $command->releaseId, $status));
        }

        // release_contents is the source of truth for "staged in this release" — it
        // is written on stage and DELETED on removal (the version counter is kept).
        // So this guards both never-staged AND already-removed (idempotent → 404),
        // and avoids appending a redundant second tombstone.
        $staged = DB::table('release_contents')
            ->where('release_id', $command->releaseId)
            ->where('aggregate_type', $command->targetAggregateType)
            ->where('aggregate_id', $command->targetAggregateId)
            ->exists();

        if (! $staged) {
            abort(404, sprintf(
                'Aggregate [%s:%s] is not staged in release [%s].',
                $command->targetAggregateType,
                $command->targetAggregateId,
                $command->releaseId,
            ));
        }

        // The locked current release-scoped version serializes concurrent removes and
        // is the append's optimistic token (read under FOR UPDATE inside the CommandBus
        // transaction). Removal is a detach, not a content edit, so there is no
        // submitted-version optimistic check — the row lock is the concurrency guard.
        $releaseVersion = $this->releaseVersions->lockAndReadVersion(
            $command->releaseId,
            $command->targetAggregateType,
            $command->targetAggregateId,
        );

        $this->events->append(
            $this->guard->stampActor(
                new AggregateRemovedFromRelease(
                    aggregateType: $command->targetAggregateType,
                    aggregateId: $command->targetAggregateId,
                    releaseId: $command->releaseId,
                ),
                $actor,
            ),
            $command->targetAggregateType,
            $command->targetAggregateId,
            $releaseVersion,
            new AppendContext(releaseId: $command->releaseId),
        );
    }
}
