<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

final class DraftAwareProjectionDefinition
{
    /**
     * @param  array<string, string>  $draftColumns
     * @param  class-string  $projectionClass
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $projectionClass,
        public readonly string $table,
        public readonly string $primaryKey = 'id',
        public readonly string $currentVersionColumn = 'current_aggregate_version',
        public readonly array $draftColumns = [
            'payload' => 'draft_payload',
            'aggregate_version' => 'draft_aggregate_version',
            'base_event_id' => 'draft_base_event_id',
            'stale_since' => 'draft_stale_since',
        ],
    ) {}
}
