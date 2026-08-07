<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Init\Photon\VersionedState\ReleasePreviewDefinition;

final class DraftAwareProjectionRegistration
{
    /**
     * @param  class-string  $projectionClass
     * @param  array<string, string>  $draftFields
     * @param  class-string<ReleasePublishDriver>|null  $releasePublishDriver
     * @param  class-string<DraftMergeSurfaceProvider>|null  $mergeSurfaceProvider
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $projectionClass,
        public readonly string $table,
        public readonly string $primaryKey = 'id',
        public readonly string $currentVersionColumn = 'current_aggregate_version',
        public readonly array $draftFields = [
            'payload' => 'draft_payload',
            'aggregate_version' => 'draft_aggregate_version',
            'base_event_id' => 'draft_base_event_id',
            'stale_since' => 'draft_stale_since',
        ],
        public readonly ?ReleasePreviewDefinition $releasePreview = null,
        public readonly ?string $releasePublishDriver = null,
        public readonly ?string $mergeSurfaceProvider = null,
        public readonly bool $draftLockOnReleaseConflict = false,
    ) {}
}
