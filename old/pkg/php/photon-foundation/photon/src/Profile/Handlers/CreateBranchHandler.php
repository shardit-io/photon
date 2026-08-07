<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;
use Init\Photon\Profile\Branches\ProfileBranchSourceRevisionValidationContext;
use Init\Photon\Profile\Commands\CreateBranch;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Support\ProfileAggregateId;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profiles\Exceptions\ProfileBranchAlreadyExistsException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\VersionedState\EventStore;

final class CreateBranchHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProfileBranchProjectionReader $branchProjectionReader,
        private readonly ProfileBranchSourceRevisionValidationContext $sourceRevisionValidationContext,
    ) {}

    public function handle(CreateBranch $command): void
    {
        if (ProfileAggregateId::isBlank($command->profileId)) {
            throw new \InvalidArgumentException('Profile aggregate ids must not be blank.');
        }

        if (
            ! ProfileAggregateId::hasExactFormatting($command->profileId)
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($command->profileId)
        ) {
            throw new \InvalidArgumentException('Profile aggregate ids must use canonical lower-case UUID text.');
        }

        $branchName = ProfileBranchName::normalize($command->branchName);

        if ($branchName === '') {
            throw new \InvalidArgumentException('Branch name is required.');
        }

        if (! ProfileBranchName::isSafeAscii($branchName)) {
            throw new \InvalidArgumentException('Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.');
        }

        if (ProfileBranchName::isReservedMain($branchName)) {
            throw new \InvalidArgumentException(sprintf('Branch name "%s" is reserved.', ProfileBranchName::MAIN));
        }

        if ($this->visibleBranchExists($command->profileId, $branchName)) {
            throw new ProfileBranchAlreadyExistsException("Branch [{$branchName}] already exists.");
        }

        $this->assertSourceRevisionBelongsToProfile($command->profileId, $command->fromRevisionId);

        $this->sourceRevisionValidationContext->withValidatedSourceRevision(
            $command->profileId,
            $branchName,
            $command->fromRevisionId,
            function () use ($branchName, $command): void {
                $this->events->append(
                    new ProfileBranchCreated(
                        profileId: $command->profileId,
                        branchName: $branchName,
                        fromRevisionId: $command->fromRevisionId,
                        actor: $command->actor,
                    ),
                    Profile::TYPE,
                    $command->profileId,
                    $command->expectedAggregateVersion,
                );
            },
        );
    }

    private function assertSourceRevisionBelongsToProfile(string $profileId, string $revisionId): void
    {
        if (
            ProfileAggregateId::normalize($revisionId) !== $revisionId
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($revisionId)
        ) {
            throw new \InvalidArgumentException('Profile revision ids must use canonical lower-case UUID text.');
        }

        $resolvedRevisionId = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->whereKey($revisionId)
            ->select('id')
            ->value('id');

        if (! is_scalar($resolvedRevisionId) || (string) $resolvedRevisionId === '') {
            throw new ProfileWorkspaceNotFoundException('Website profile revision not found.');
        }
    }

    private function visibleBranchExists(string $profileId, string $branchName): bool
    {
        return $this->branchProjectionReader->exists($profileId, $branchName);
    }
}
