<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\AttachProfileRevisionToRelease;
use Init\Photon\Profile\Events\ProfileRevisionAttachedToRelease;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseView;

final class AttachProfileRevisionToReleaseHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(AttachProfileRevisionToRelease $command): void
    {
        $release = ReleaseView::query()->find($command->releaseId);

        if (! $release instanceof ReleaseView) {
            abort(404, "Release [{$command->releaseId}] not found.");
        }

        if ($release->status !== Release::STATUS_DRAFT) {
            abort(409, "Release [{$command->releaseId}] is not in draft status.");
        }

        $profile = ProfileView::query()->find($command->profileId);

        if (! $profile instanceof ProfileView) {
            abort(404, "Profile [{$command->profileId}] not found.");
        }

        $revision = ProfileRevisionView::query()->find($command->revisionId);

        if (! $revision instanceof ProfileRevisionView) {
            abort(404, "Revision [{$command->revisionId}] not found.");
        }

        $this->events->append(
            new ProfileRevisionAttachedToRelease(
                profileId: $command->profileId,
                releaseId: $command->releaseId,
                revisionId: $command->revisionId,
                branchName: (string) $revision->branch_name,
                profile: [
                    'key' => $profile->key,
                    'name' => (string) $profile->name,
                    'status' => (string) $profile->status,
                    'active_branch' => (string) $profile->active_branch,
                    'main_branch_locked' => (bool) $profile->main_branch_locked,
                    'source' => is_array($profile->source) ? $profile->source : ['type' => 'blank'],
                    'meta' => is_array($profile->meta) ? $profile->meta : [],
                ],
                treeHash: (string) $revision->tree_hash,
                tree: is_array($revision->tree) ? $revision->tree : [],
                actor: $command->actor,
            ),
            Profile::TYPE,
            $command->profileId,
            null,
            new AppendContext(releaseId: $command->releaseId),
        );
    }
}
