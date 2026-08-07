<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\CommitWorkspace;
use Init\Photon\Profile\Events\WorkspaceCommitted;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\EventStore;

final class CommitWorkspaceHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(CommitWorkspace $command): void
    {
        $normalizedTree = WebsiteProfileTree::normalize($command->tree);
        $treeHash = WebsiteProfileTree::hash($normalizedTree);
        $revisionId = (string) Str::uuid();

        $this->events->append(
            new WorkspaceCommitted(
                profileId: $command->profileId,
                revisionId: $revisionId,
                branchName: $command->branchName,
                parents: $command->parents,
                message: $command->message,
                changeSummary: $command->changeSummary,
                treeHash: $treeHash,
                tree: $normalizedTree,
                actor: $command->actor,
            ),
            Profile::TYPE,
            $command->profileId,
            $command->expectedAggregateVersion,
        );
    }
}
