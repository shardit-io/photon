<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Projectors;

use DateTimeImmutable;
use DateTimeZone;
use Init\Photon\Profile\Branches\ProfileBranchDirectWritePolicy;
use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;
use Init\Photon\Profile\Branches\ProfileBranchProjectionWriter;
use Init\Photon\Profile\Branches\ProfileBranchSourceRevisionValidationContext;
use Init\Photon\Profile\Events\ProfileActivated;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileBranchesMerged;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\Profile\Events\ProfileMainBranchLocked;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Events\WorkspaceCommitted;
use Init\Photon\Profile\Support\ProfileAggregateId;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;

final class ProfileProjector extends Projector
{
    /**
     * Branch projection storage has one supported write owner: this projector
     * reaches photon_profile_branches only through the writer contract, even
     * when replaying imported legacy branches.
     */
    public function __construct(
        private readonly ProjectorContext $projectorContext,
        private readonly ProfileBranchProjectionWriter $branchProjectionWriter,
        private readonly ProfileBranchProjectionReader $branchProjectionReader,
        private readonly ProfileBranchSourceRevisionValidationContext $sourceRevisionValidationContext,
    ) {}

    protected function applyProfileSnapshotImported(ProfileSnapshotImported $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $recordedAtString = $this->formatTimestamp($recordedAt);
        $importedAt = $event->metadata->importedAt?->setTimezone(new DateTimeZone('UTC')) ?? $recordedAt;
        $importedAtString = $this->formatTimestamp($importedAt);

        ProfileRevisionView::query()->updateOrCreate(
            ['id' => $event->legacyRevisionId],
            [
                'profile_id' => $event->profileId,
                'branch_name' => $event->branchName,
                'parents' => array_values($event->parents),
                'message' => $event->message,
                'actor' => $event->actor,
                'change_summary' => $event->changeSummary,
                'tree_hash' => $event->treeHash,
                'tree' => $event->tree,
                'recorded_at' => $recordedAtString,
                'imported_at' => $importedAtString,
                'created_at' => $importedAtString,
                'updated_at' => $importedAtString,
            ],
        );

        $current = ProfileView::query()->find($event->profileId);

        if (! $this->shouldReplaceHead($current, $recordedAt, $event->legacyRevisionId)) {
            return;
        }

        ProfileView::query()->updateOrCreate(
            ['id' => $event->profileId],
            [
                'key' => $this->nullableString($event->profile['key'] ?? null),
                'name' => $this->stringOrDefault($event->profile['name'] ?? null, 'Profile'),
                'status' => $this->stringOrDefault($event->profile['status'] ?? null, 'draft'),
                'active_branch' => $this->stringOrDefault($event->profile['active_branch'] ?? null, 'main'),
                'main_branch_locked' => (bool) ($event->profile['main_branch_locked'] ?? false),
                'source' => is_array($event->profile['source'] ?? null) ? $event->profile['source'] : ['type' => 'blank'],
                'meta' => is_array($event->profile['meta'] ?? null) ? $event->profile['meta'] : [],
                'latest_revision_id' => $event->legacyRevisionId,
                'latest_branch_name' => $event->branchName,
                'latest_tree' => $event->tree,
                'latest_tree_hash' => $event->treeHash,
                'latest_recorded_at' => $recordedAtString,
                'latest_imported_at' => $importedAtString,
                'created_at' => $current?->created_at?->toDateTimeString() ?? $recordedAtString,
                'updated_at' => $importedAtString,
            ],
        );
    }

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);

        ProfileRevisionView::query()->updateOrCreate(
            ['id' => $event->revisionId],
            [
                'profile_id' => $event->profileId,
                'branch_name' => 'main',
                'parents' => [],
                'message' => 'Initial profile revision',
                'actor' => $event->actor,
                'change_summary' => ['created' => true],
                'tree_hash' => $event->treeHash,
                'tree' => $event->tree,
                'recorded_at' => $ts,
                'imported_at' => $ts,
                'created_at' => $ts,
                'updated_at' => $ts,
            ],
        );

        ProfileView::query()->updateOrCreate(
            ['id' => $event->profileId],
            [
                'key' => $this->nullableString($event->key),
                'name' => $event->name,
                'status' => 'draft',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => $event->source,
                'meta' => $event->meta,
                'latest_revision_id' => $event->revisionId,
                'latest_branch_name' => 'main',
                'latest_tree' => $event->tree,
                'latest_tree_hash' => $event->treeHash,
                'latest_recorded_at' => $ts,
                'latest_imported_at' => $ts,
                'created_at' => $ts,
                'updated_at' => $ts,
            ],
        );

        $this->upsertBranchRow(
            profileId: $event->profileId,
            name: 'main',
            headRevisionId: $event->revisionId,
            createdFromRevisionId: $event->revisionId,
            isMain: true,
            isLocked: false,
            actor: $event->actor,
            ts: $ts,
        );

    }

    protected function applyProfileActivated(ProfileActivated $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);

        ProfileView::query()
            ->where('id', '!=', $event->profileId)
            ->where('status', 'active')
            ->update(['status' => 'draft', 'updated_at' => $ts]);

        ProfileView::query()
            ->where('id', $event->profileId)
            ->update(['status' => 'active', 'active_branch' => $event->branchName, 'updated_at' => $ts]);

    }

    protected function applyProfileMainBranchLocked(ProfileMainBranchLocked $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);

        ProfileView::query()
            ->where('id', $event->profileId)
            ->update(['main_branch_locked' => $event->locked, 'updated_at' => $ts]);

        $this->branchProjectionWriter->updateMainBranchLock($event->profileId, $event->locked, $ts);
    }

    protected function applyProfileBranchCreated(ProfileBranchCreated $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);
        $branchName = ProfileBranchName::normalize($event->branchName);

        if ($branchName === '') {
            throw new \LogicException('ProfileProjector requires a non-empty branch name after normalization.');
        }

        if (! ProfileBranchName::isSafeAscii($branchName)) {
            throw new \LogicException('ProfileProjector only accepts safe ASCII branch names.');
        }

        if (ProfileBranchName::isReservedMain($branchName)) {
            throw new \LogicException(sprintf(
                'ProfileProjector rejects reserved branch name "%s".',
                ProfileBranchName::MAIN,
            ));
        }

        $sourceRevisionId = $this->sourceRevisionId($event->profileId, $branchName, $event->fromRevisionId);

        if ($this->branchProjectionWriter->upsertNonMainBranch(
            profileId: $event->profileId,
            name: $branchName,
            headRevisionId: $sourceRevisionId,
            createdFromRevisionId: $sourceRevisionId,
            actor: $event->actor,
            ts: $ts,
        )) {
            return;
        }

        if (is_array($this->branchProjectionReader->branch($event->profileId, $branchName))) {
            throw new \LogicException(sprintf(
                'ProfileProjector rejects already visible branch name "%s" for profile "%s".',
                $branchName,
                $event->profileId,
            ));
        }

        throw new \LogicException(sprintf(
            'ProfileProjector requires an existing projected main branch before branching; profile "%s" was not found or has no main branch projection.',
            $event->profileId,
        ));
    }

    protected function applyProfileBranchImported(ProfileBranchImported $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $importedAt = $event->metadata->importedAt?->setTimezone(new DateTimeZone('UTC')) ?? $recordedAt;
        $ts = $this->formatTimestamp($importedAt);

        // Legacy import remains the only sanctioned exception path, but it
        // still materializes branch state through the same projection writer.
        $this->upsertBranchRow(
            profileId: $event->profileId,
            name: $event->branchName,
            headRevisionId: $event->headRevisionId,
            createdFromRevisionId: $event->createdFromRevisionId ?? $event->headRevisionId,
            isMain: $event->isMain,
            isLocked: $event->isLocked,
            actor: $event->createdBy,
            ts: $ts,
            directWritePolicy: $event->directWritePolicy,
        );

        if (! $event->isMain || $event->branchState !== ProfileBranchImported::STATE_PUBLISHED) {
            return;
        }

        ProfileView::query()
            ->where('id', $event->profileId)
            ->update([
                'main_branch_locked' => $event->isLocked,
                'updated_at' => $ts,
            ]);
    }

    protected function applyProfileAuditImported(ProfileAuditImported $event): void
    {
        // Audit log entries are preserved as immutable events in photon_events;
        // no read-model projection needed today. Kept explicit (mirrors
        // Profile::applyProfileAuditImported) so future audit-projection work
        // has an obvious extension point.
    }

    protected function applyWorkspaceCommitted(WorkspaceCommitted $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);

        ProfileRevisionView::query()->updateOrCreate(
            ['id' => $event->revisionId],
            [
                'profile_id' => $event->profileId,
                'branch_name' => $event->branchName,
                'parents' => $event->parents,
                'message' => $event->message,
                'actor' => $event->actor,
                'change_summary' => $event->changeSummary,
                'tree_hash' => $event->treeHash,
                'tree' => $event->tree,
                'recorded_at' => $ts,
                'imported_at' => $ts,
                'created_at' => $ts,
                'updated_at' => $ts,
            ],
        );

        ProfileView::query()
            ->where('id', $event->profileId)
            ->update([
                'latest_revision_id' => $event->revisionId,
                'latest_branch_name' => $event->branchName,
                'latest_tree' => json_encode($event->tree),
                'latest_tree_hash' => $event->treeHash,
                'latest_recorded_at' => $ts,
                'latest_imported_at' => $ts,
                'updated_at' => $ts,
            ]);

        $this->branchProjectionWriter->updateHeadRevisionId($event->profileId, $event->branchName, $event->revisionId, $ts);

    }

    protected function applyProfileBranchesMerged(ProfileBranchesMerged $event): void
    {
        $recordedAt = $this->currentRecordedAt();
        $ts = $this->formatTimestamp($recordedAt);

        ProfileRevisionView::query()->updateOrCreate(
            ['id' => $event->revisionId],
            [
                'profile_id' => $event->profileId,
                'branch_name' => $event->targetBranch,
                'parents' => $event->parents,
                'message' => $event->message,
                'actor' => $event->actor,
                'change_summary' => $event->changeSummary,
                'tree_hash' => $event->treeHash,
                'tree' => $event->tree,
                'recorded_at' => $ts,
                'imported_at' => $ts,
                'created_at' => $ts,
                'updated_at' => $ts,
            ],
        );

        ProfileView::query()
            ->where('id', $event->profileId)
            ->update([
                'latest_revision_id' => $event->revisionId,
                'latest_branch_name' => $event->targetBranch,
                'latest_tree' => json_encode($event->tree),
                'latest_tree_hash' => $event->treeHash,
                'latest_recorded_at' => $ts,
                'latest_imported_at' => $ts,
                'updated_at' => $ts,
            ]);

        $this->branchProjectionWriter->updateHeadRevisionId($event->profileId, $event->targetBranch, $event->revisionId, $ts);

    }

    private function shouldReplaceHead(?ProfileView $current, DateTimeImmutable $recordedAt, string $legacyRevisionId): bool
    {
        if ($current === null) {
            return true;
        }

        $currentRecordedAt = $current->latest_recorded_at;

        if (! $currentRecordedAt instanceof DateTimeImmutable) {
            return true;
        }

        if ($recordedAt > $currentRecordedAt) {
            return true;
        }

        if ($recordedAt < $currentRecordedAt) {
            return false;
        }

        return $legacyRevisionId > (string) ($current->latest_revision_id ?? '');
    }

    private function currentRecordedAt(): DateTimeImmutable
    {
        return $this->projectorContext->currentDispatch()?->recordedAt
            ?? throw new \LogicException('ProfileProjector requires a dispatch context.');
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function stringOrDefault(mixed $value, string $default): string
    {
        $normalized = $this->nullableString($value);

        return $normalized ?? $default;
    }

    private function sourceRevisionId(string $profileId, string $branchName, string $sourceRevisionId): string
    {
        if (
            ProfileAggregateId::normalize($sourceRevisionId) !== $sourceRevisionId
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($sourceRevisionId)
        ) {
            throw new \LogicException('ProfileProjector requires a canonical lower-case UUID source revision id.');
        }

        if ($this->sourceRevisionValidationContext->isValidated($profileId, $branchName, $sourceRevisionId)) {
            return $sourceRevisionId;
        }

        $resolvedRevisionId = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->whereKey($sourceRevisionId)
            ->select('id')
            ->value('id');

        if (! is_scalar($resolvedRevisionId) || (string) $resolvedRevisionId === '') {
            throw new \LogicException(sprintf(
                'ProfileProjector requires source revision "%s" to belong to profile "%s".',
                $sourceRevisionId,
                $profileId,
            ));
        }

        return $sourceRevisionId;
    }

    /**
     * @param  array<string, mixed>  $actor
     */
    private function upsertBranchRow(
        string $profileId,
        string $name,
        string $headRevisionId,
        string $createdFromRevisionId,
        bool $isMain,
        bool $isLocked,
        array $actor,
        string $ts,
        string $directWritePolicy = ProfileBranchDirectWritePolicy::ALLOWED,
    ): void {
        $this->branchProjectionWriter->upsertBranch(
            profileId: $profileId,
            name: $name,
            headRevisionId: $headRevisionId,
            createdFromRevisionId: $createdFromRevisionId,
            isMain: $isMain,
            isLocked: $isLocked,
            actor: $actor,
            ts: $ts,
            directWritePolicy: $directWritePolicy,
        );
    }
}
