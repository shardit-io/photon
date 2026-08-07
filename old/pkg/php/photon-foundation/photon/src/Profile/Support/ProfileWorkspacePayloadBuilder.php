<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Support;

use DateTimeInterface;
use Init\Photon\Profile\Branches\ProfileBranchDirectWritePolicy;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Models\WebsiteProfile;
use Init\Photon\Profiles\Models\WebsiteProfileBranch;
use Init\Photon\Profiles\Models\WebsiteProfileRevision;
use Init\Photon\Profiles\Support\WebsiteProfileTree;

final class ProfileWorkspacePayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function importedProfilePayloadFromLegacy(WebsiteProfile $profile): array
    {
        return [
            'key' => is_string($profile->key) && $profile->key !== '' ? $profile->key : null,
            'name' => (string) $profile->name,
            'status' => (string) $profile->status,
            'active_branch' => $this->stringOrDefault($profile->active_branch ?? null, 'main'),
            'main_branch_locked' => (bool) $profile->main_branch_locked,
            'source' => $this->normalizeSource($profile->source),
            'meta' => is_array($profile->meta) ? $profile->meta : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function importedProfilePayloadFromRow(array $profile): array
    {
        return [
            'key' => $this->nullableString($profile['key'] ?? null),
            'name' => $this->stringOrDefault($profile['name'] ?? null, ''),
            'status' => $this->stringOrDefault($profile['status'] ?? null, 'draft'),
            'active_branch' => $this->stringOrDefault($profile['active_branch'] ?? null, 'main'),
            'main_branch_locked' => (bool) ($profile['main_branch_locked'] ?? false),
            'source' => $this->normalizeSource($profile['source'] ?? null),
            'meta' => is_array($profile['meta'] ?? null) ? $profile['meta'] : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profilePayloadFromLegacy(WebsiteProfile $profile, string $mainDirectWritePolicy): array
    {
        return [
            'id' => (string) $profile->getKey(),
            'key' => $profile->key,
            'name' => $profile->name,
            'status' => $profile->status,
            'activeBranch' => $profile->active_branch,
            'active_branch' => $profile->active_branch,
            'source' => $this->normalizeSource($profile->source),
            'branchPolicies' => [
                'mainLocked' => (bool) $profile->main_branch_locked,
                'mainDirectWritePolicy' => $this->normalizeDirectWritePolicy($mainDirectWritePolicy),
            ],
            'createdAt' => $this->jsonTimestamp($profile->created_at),
            'updatedAt' => $this->jsonTimestamp($profile->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profilePayloadFromProjection(ProfileView $profile, string $mainDirectWritePolicy): array
    {
        return [
            'id' => (string) $profile->getKey(),
            'key' => $profile->key,
            'name' => $profile->name,
            'status' => $profile->status,
            'activeBranch' => $profile->active_branch,
            'active_branch' => $profile->active_branch,
            'source' => $this->normalizeSource($profile->source),
            'branchPolicies' => [
                'mainLocked' => (bool) $profile->main_branch_locked,
                'mainDirectWritePolicy' => $this->normalizeDirectWritePolicy($mainDirectWritePolicy),
            ],
            'createdAt' => $this->jsonTimestamp($profile->created_at),
            'updatedAt' => $this->jsonTimestamp($profile->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function branchPayloadFromLegacy(WebsiteProfileBranch $branch): array
    {
        return $this->branchPayload(
            id: (string) $branch->getKey(),
            profileId: (string) $branch->profile_id,
            name: (string) $branch->name,
            headRevisionId: $this->nullableString($branch->head_revision_id),
            createdFromRevisionId: $this->nullableString($branch->created_from_revision_id),
            isMain: (bool) $branch->is_main,
            isLocked: (bool) $branch->is_locked,
            directWritePolicy: $branch->direct_write_policy,
        );
    }

    /**
     * @param  array<string, mixed>  $branch
     * @return array<string, mixed>
     */
    public function branchPayloadFromImported(array $branch): array
    {
        return $this->branchPayload(
            id: $this->stringOrDefault($branch['legacy_branch_id'] ?? null, ''),
            profileId: $this->stringOrDefault($branch['profile_id'] ?? null, ''),
            name: $this->stringOrDefault($branch['name'] ?? null, 'main'),
            headRevisionId: $this->nullableString($branch['head_revision_id'] ?? null),
            createdFromRevisionId: $this->nullableString($branch['created_from_revision_id'] ?? null),
            isMain: (bool) ($branch['is_main'] ?? false),
            isLocked: (bool) ($branch['is_locked'] ?? false),
            directWritePolicy: $branch['direct_write_policy'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function branchPolicyFromLegacy(WebsiteProfileBranch $branch): array
    {
        return $this->branchPolicyPayload(
            isMain: (bool) $branch->is_main,
            isLocked: (bool) $branch->is_locked,
            directWritePolicy: $branch->direct_write_policy,
        );
    }

    /**
     * @param  array<string, mixed>  $branch
     * @return array<string, mixed>
     */
    public function branchPolicyFromImported(array $branch): array
    {
        return $this->branchPolicyPayload(
            isMain: (bool) ($branch['is_main'] ?? false),
            isLocked: (bool) ($branch['is_locked'] ?? false),
            directWritePolicy: $branch['direct_write_policy'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function revisionPayloadFromLegacy(WebsiteProfileRevision $revision): array
    {
        return [
            'id' => (string) $revision->getKey(),
            'profileId' => (string) $revision->profile_id,
            'branch' => $revision->branch_name,
            'branchName' => $revision->branch_name,
            'parents' => is_array($revision->parents) ? $revision->parents : [],
            'message' => $revision->message,
            'actor' => is_array($revision->actor) ? $revision->actor : [],
            'changeSummary' => is_array($revision->change_summary) ? $revision->change_summary : [],
            'treeHash' => $revision->tree_hash,
            'createdAt' => $this->jsonTimestamp($revision->created_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function revisionPayloadFromProjection(ProfileRevisionView $revision): array
    {
        return [
            'id' => (string) $revision->getKey(),
            'profileId' => (string) $revision->profile_id,
            'branch' => $revision->branch_name,
            'branchName' => $revision->branch_name,
            'parents' => is_array($revision->parents) ? $revision->parents : [],
            'message' => $revision->message,
            'actor' => is_array($revision->actor) ? $revision->actor : [],
            'changeSummary' => is_array($revision->change_summary) ? $revision->change_summary : [],
            'treeHash' => $revision->tree_hash,
            'createdAt' => $this->jsonTimestamp($revision->recorded_at ?? $revision->created_at),
        ];
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public function normalizedSnapshot(array $tree): array
    {
        return WebsiteProfileTree::normalize($tree);
    }

    public function normalizeDirectWritePolicy(mixed $policy): string
    {
        return ProfileBranchDirectWritePolicy::normalizeForRead($policy);
    }

    /**
     * @return array<string, mixed>
     */
    private function branchPayload(
        string $id,
        string $profileId,
        string $name,
        ?string $headRevisionId,
        ?string $createdFromRevisionId,
        bool $isMain,
        bool $isLocked,
        mixed $directWritePolicy,
    ): array {
        $normalizedPolicy = $this->normalizeDirectWritePolicy($directWritePolicy);

        return [
            'id' => $id,
            'profileId' => $profileId,
            'name' => $name,
            'head_revision_id' => $headRevisionId,
            'headRevisionId' => $headRevisionId,
            'created_from_revision_id' => $createdFromRevisionId,
            'createdFromRevisionId' => $createdFromRevisionId,
            'is_main' => $isMain,
            'isMain' => $isMain,
            'is_locked' => $isLocked,
            'isLocked' => $isLocked,
            'direct_write_policy' => $normalizedPolicy,
            'directWritePolicy' => $normalizedPolicy,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function branchPolicyPayload(bool $isMain, bool $isLocked, mixed $directWritePolicy): array
    {
        return [
            'isMainBranch' => $isMain,
            'isLocked' => $isLocked,
            'directWritePolicy' => $this->normalizeDirectWritePolicy($directWritePolicy),
            'lockReason' => $isLocked ? 'Branch is locked.' : null,
            'lockedAt' => null,
            'lockedBy' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeSource(mixed $source): array
    {
        if (! is_array($source) || ! is_string($source['type'] ?? null)) {
            return ['type' => 'blank'];
        }

        return $source;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private function stringOrDefault(mixed $value, string $default): string
    {
        return $this->nullableString($value) ?? $default;
    }

    private function jsonTimestamp(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface
            ? $value->format(DATE_ATOM)
            : null;
    }
}
