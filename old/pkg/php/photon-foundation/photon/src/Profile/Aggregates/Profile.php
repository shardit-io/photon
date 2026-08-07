<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Aggregates;

use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Events\ProfileActivated;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileBranchesMerged;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\Profile\Events\ProfileMainBranchLocked;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Events\WorkspaceCommitted;
use Init\Photon\Profile\Support\ProfileAggregateId;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\ValidatesAggregateId;

final class Profile extends Aggregate implements InspectableAggregateState, ValidatesAggregateId
{
    public const TYPE = 'profile';

    /**
     * @var array<string, mixed>
     */
    private array $profile = [];

    /**
     * @var array<string, mixed>
     */
    private array $snapshot = [];

    private ?string $latestRevisionId = null;

    private ?string $latestBranchName = null;

    private ?string $latestTreeHash = null;

    private bool $exists = false;

    private bool $mainBranchLocked = false;

    /** @var list<string> */
    private array $branchNames = [];

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public static function assertAggregateId(string $aggregateId): void
    {
        if (ProfileAggregateId::isBlank($aggregateId)) {
            throw new \InvalidArgumentException('Profile aggregate ids must not be blank.');
        }

        if (
            ! ProfileAggregateId::hasExactFormatting($aggregateId)
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($aggregateId)
        ) {
            throw new \InvalidArgumentException('Profile aggregate ids must use canonical lower-case UUID text.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        return $this->profile;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->snapshot;
    }

    public function latestRevisionId(): ?string
    {
        return $this->latestRevisionId;
    }

    public function latestBranchName(): ?string
    {
        return $this->latestBranchName;
    }

    public function latestTreeHash(): ?string
    {
        return $this->latestTreeHash;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function mainBranchLocked(): bool
    {
        return $this->mainBranchLocked;
    }

    /** @return list<string> */
    public function branchNames(): array
    {
        return $this->branchNames;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'profile' => $this->profile,
            'snapshot' => $this->snapshot,
            'latest_revision_id' => $this->latestRevisionId,
            'latest_branch_name' => $this->latestBranchName,
            'latest_tree_hash' => $this->latestTreeHash,
            'main_branch_locked' => $this->mainBranchLocked,
            'branch_names' => $this->branchNames,
        ];
    }

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->profile = [
            'key' => $event->key,
            'name' => $event->name,
            'status' => $event->activate ? 'active' : 'draft',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'source' => $event->source,
            'meta' => $event->meta,
        ];
        $this->snapshot = $event->tree;
        $this->latestRevisionId = $event->revisionId;
        $this->latestBranchName = 'main';
        $this->latestTreeHash = $event->treeHash;
        $this->mainBranchLocked = false;
        $this->branchNames = ['main'];
        $this->exists = true;
    }

    protected function applyProfileActivated(ProfileActivated $event): void
    {
        $this->profile = array_merge($this->profile, ['status' => 'active']);
    }

    protected function applyProfileMainBranchLocked(ProfileMainBranchLocked $event): void
    {
        $this->mainBranchLocked = $event->locked;
        $this->profile = array_merge($this->profile, ['main_branch_locked' => $event->locked]);
    }

    protected function applyProfileBranchCreated(ProfileBranchCreated $event): void
    {
        $this->recordBranchName($event->branchName());
    }

    protected function applyProfileWasBranched(ProfileWasBranched $event): void
    {
        $this->recordBranchName($event->branchName());
    }

    protected function applyWorkspaceCommitted(WorkspaceCommitted $event): void
    {
        $this->snapshot = $event->tree;
        $this->latestRevisionId = $event->revisionId;
        $this->latestBranchName = $event->branchName;
        $this->latestTreeHash = $event->treeHash;
    }

    protected function applyProfileBranchesMerged(ProfileBranchesMerged $event): void
    {
        $this->snapshot = $event->tree;
        $this->latestRevisionId = $event->revisionId;
        $this->latestBranchName = $event->targetBranch;
        $this->latestTreeHash = $event->treeHash;
    }

    protected function applyProfileSnapshotImported(ProfileSnapshotImported $event): void
    {
        $this->profile = $event->profile;
        $this->snapshot = $event->tree;
        $this->latestRevisionId = $event->legacyRevisionId;
        $this->latestBranchName = $event->branchName;
        $this->latestTreeHash = $event->treeHash;
        $this->exists = true;
    }

    protected function applyProfileBranchImported(ProfileBranchImported $event): void
    {
        $this->profile = $event->profile;
        $this->snapshot = $event->tree;
        $this->latestRevisionId = $event->headRevisionId;
        $this->latestBranchName = $event->branchName;
        $this->latestTreeHash = $event->treeHash;
        $this->exists = true;
    }

    protected function applyProfileAuditImported(ProfileAuditImported $event): void {}

    private function recordBranchName(string $branchName): void
    {
        $normalizedBranchName = ProfileBranchName::normalize($branchName);

        if ($normalizedBranchName === '') {
            throw new \InvalidArgumentException('Branch name cannot be empty or whitespace-only.');
        }

        if (! ProfileBranchName::isSafeAscii($normalizedBranchName)) {
            throw new \InvalidArgumentException('Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.');
        }

        if (ProfileBranchName::isReservedMain($normalizedBranchName)) {
            throw new \InvalidArgumentException(sprintf(
                'Branch name "%s" is reserved.',
                ProfileBranchName::MAIN,
            ));
        }

        if (! in_array($normalizedBranchName, $this->branchNames, true)) {
            $this->branchNames[] = $normalizedBranchName;
        }
    }
}
