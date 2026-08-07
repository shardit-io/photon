<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Releases;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileRevisionAttachedToRelease;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;

final class ProfileReleasePreviewDriver implements ReleasePreviewDriver
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    public function apply(Event $event, ProjectorDispatchContext $context): void
    {
        if ($event instanceof ProfileBranchImported) {
            $this->applyBranchImported($event, $context);

            return;
        }

        if ($event instanceof ProfileRevisionAttachedToRelease) {
            $this->applyRevisionAttached($event, $context);

            return;
        }

        throw new \LogicException(sprintf(
            'Profile releases do not support staged events of type [%s].',
            $event::class,
        ));
    }

    private function applyBranchImported(ProfileBranchImported $event, ProjectorDispatchContext $context): void
    {
        $timestamp = $this->formatTimestamp($context->recordedAt);
        $importedAt = $event->metadata->importedAt?->setTimezone(new \DateTimeZone('UTC')) ?? $context->recordedAt;

        $this->connection()->table('photon_profile_release_previews')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'profile_id' => $context->aggregateId,
            ],
            [
                'branch_name' => $event->branchName,
                'branch_state' => $event->branchState,
                'legacy_branch_id' => $event->legacyBranchId,
                'head_revision_id' => $event->headRevisionId,
                'created_from_revision_id' => $event->createdFromRevisionId,
                'is_main' => $event->isMain,
                'is_locked' => $event->isLocked,
                'direct_write_policy' => $event->directWritePolicy,
                'created_by' => $this->encodeJson($event->createdBy),
                'meta' => $this->encodeJson($event->meta),
                'profile' => $this->encodeJson($event->profile),
                'release_payload' => $this->encodeJson([
                    'profile' => $event->profile,
                    'branch' => [
                        'name' => $event->branchName,
                        'state' => $event->branchState,
                        'legacy_branch_id' => $event->legacyBranchId,
                        'head_revision_id' => $event->headRevisionId,
                        'created_from_revision_id' => $event->createdFromRevisionId,
                        'is_main' => $event->isMain,
                        'is_locked' => $event->isLocked,
                        'direct_write_policy' => $event->directWritePolicy,
                    ],
                    'tree_hash' => $event->treeHash,
                    'tree' => $event->tree,
                ]),
                'release_aggregate_version' => $context->aggregateVersion,
                'tree_hash' => $event->treeHash,
                'tree' => $this->encodeJson($event->tree),
                'recorded_at' => $timestamp,
                'imported_at' => $this->formatTimestamp($importedAt),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );

        $this->connection()->table('release_contents')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'aggregate_type' => $context->aggregateType,
                'aggregate_id' => $context->aggregateId,
            ],
            [
                'summary' => json_encode([
                    'profile_name' => $event->profile['name'] ?? 'Profile',
                    'branch_name' => $event->branchName,
                    'branch_state' => $event->branchState,
                    'legacy_branch_id' => $event->legacyBranchId,
                    'head_revision_id' => $event->headRevisionId,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    private function applyRevisionAttached(ProfileRevisionAttachedToRelease $event, ProjectorDispatchContext $context): void
    {
        $timestamp = $this->formatTimestamp($context->recordedAt);

        $this->connection()->table('photon_profile_release_previews')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'profile_id' => $context->aggregateId,
            ],
            [
                'branch_name' => $event->branchName,
                'branch_state' => 'active',
                'legacy_branch_id' => null,
                'head_revision_id' => $event->revisionId,
                'created_from_revision_id' => null,
                'is_main' => false,
                'is_locked' => false,
                'direct_write_policy' => 'allowed',
                'created_by' => $this->encodeJson($event->actor),
                'meta' => $this->encodeJson([]),
                'profile' => $this->encodeJson($event->profile),
                'release_payload' => $this->encodeJson([
                    'profile' => $event->profile,
                    'branch' => [
                        'name' => $event->branchName,
                        'state' => 'active',
                        'legacy_branch_id' => null,
                        'head_revision_id' => $event->revisionId,
                        'created_from_revision_id' => null,
                        'is_main' => false,
                        'is_locked' => false,
                        'direct_write_policy' => 'allowed',
                    ],
                    'tree_hash' => $event->treeHash,
                    'tree' => $event->tree,
                ]),
                'release_aggregate_version' => $context->aggregateVersion,
                'tree_hash' => $event->treeHash,
                'tree' => $this->encodeJson($event->tree),
                'recorded_at' => $timestamp,
                'imported_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );

        $this->connection()->table('release_contents')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'aggregate_type' => $context->aggregateType,
                'aggregate_id' => $context->aggregateId,
            ],
            [
                'summary' => json_encode([
                    'profile_name' => $event->profile['name'] ?? 'Profile',
                    'branch_name' => $event->branchName,
                    'branch_state' => 'active',
                    'legacy_branch_id' => null,
                    'head_revision_id' => $event->revisionId,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    public function cleanup(string $releaseId, string $aggregateId): void
    {
        $this->connection()->table('photon_profile_release_previews')
            ->where('release_id', $releaseId)
            ->where('profile_id', $aggregateId)
            ->delete();
    }

    private function formatTimestamp(\DateTimeImmutable $timestamp): string
    {
        return $timestamp->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodeJson(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
