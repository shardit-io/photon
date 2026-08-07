<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\MergeBranches;
use Init\Photon\Profile\Events\ProfileBranchesMerged;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profiles\Exceptions\ProfileBranchHeadMismatchException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\EventStore;

final class MergeBranchesHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(MergeBranches $command): void
    {
        $sourceRevision = $this->resolveHeadRevision($command->profileId, $command->sourceBranch, $command->expectedSourceHeadRevisionId);
        $targetRevision = $this->resolveHeadRevision($command->profileId, $command->targetBranch, $command->expectedTargetHeadRevisionId);

        $resultTree = $this->mergeTree(
            is_array($sourceRevision->tree) ? $sourceRevision->tree : [],
            is_array($targetRevision->tree) ? $targetRevision->tree : [],
            $command->strategy,
            $command->manualResolutions,
        );

        $normalizedTree = WebsiteProfileTree::normalize($resultTree);
        $treeHash = WebsiteProfileTree::hash($normalizedTree);
        $revisionId = (string) Str::uuid();

        $this->events->append(
            new ProfileBranchesMerged(
                profileId: $command->profileId,
                revisionId: $revisionId,
                sourceBranch: $command->sourceBranch,
                targetBranch: $command->targetBranch,
                parents: [(string) $targetRevision->getKey(), (string) $sourceRevision->getKey()],
                message: $command->message,
                changeSummary: [
                    'sourceRevisionId' => (string) $sourceRevision->getKey(),
                    'targetRevisionId' => (string) $targetRevision->getKey(),
                    'strategy' => $command->strategy,
                ],
                treeHash: $treeHash,
                tree: $normalizedTree,
                actor: $command->actor,
            ),
            Profile::TYPE,
            $command->profileId,
            $command->expectedAggregateVersion,
        );
    }

    private function resolveHeadRevision(string $profileId, string $branchName, ?string $expectedRevisionId): ProfileRevisionView
    {
        $revision = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->where('branch_name', $branchName)
            ->orderByDesc('recorded_at')
            ->first();

        if ($revision === null) {
            throw new ProfileWorkspaceNotFoundException("No revision found for branch [{$branchName}] in profile [{$profileId}].");
        }

        if ($expectedRevisionId !== null && $expectedRevisionId !== (string) $revision->getKey()) {
            throw new ProfileBranchHeadMismatchException($expectedRevisionId, (string) $revision->getKey());
        }

        return $revision;
    }

    /**
     * @param  array<string, mixed>  $sourceTree
     * @param  array<string, mixed>  $targetTree
     * @param  array<string, mixed>  $manualResolutions
     * @return array<string, mixed>
     */
    private function mergeTree(array $sourceTree, array $targetTree, string $strategy, array $manualResolutions): array
    {
        if ($strategy === 'take_newest_change') {
            return array_replace_recursive($sourceTree, $targetTree);
        }

        if ($strategy === 'manual') {
            return array_replace_recursive($targetTree, $manualResolutions);
        }

        return $sourceTree;
    }
}
