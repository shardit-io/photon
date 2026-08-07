<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

final readonly class PartitionRotationResult
{
    /**
     * @param  list<string>  $createdHotPartitions
     * @param  list<string>  $archivedPartitions
     * @param  list<string>  $purgedPartitions
     * @param  list<array{partition:?string,message:string}>  $failures
     * @param  list<string>  $alarms
     */
    public function __construct(
        public array $createdHotPartitions,
        public array $archivedPartitions,
        public array $purgedPartitions,
        public array $failures,
        public array $alarms,
        public int $backfilledLegacyArchiveIndexes = 0,
        public bool $archiveDeferred = false,
        public ?array $startedWorkflow = null,
    ) {}

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }

    public function isHealthy(): bool
    {
        return $this->alarms === [] && ! $this->hasFailures();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created_hot_partitions' => $this->createdHotPartitions,
            'archived_partitions' => $this->archivedPartitions,
            'purged_partitions' => $this->purgedPartitions,
            'failures' => $this->failures,
            'alarms' => $this->alarms,
            'backfilled_legacy_archive_indexes' => $this->backfilledLegacyArchiveIndexes,
            'archive_deferred' => $this->archiveDeferred,
            'started_workflow' => $this->startedWorkflow,
            'healthy' => $this->isHealthy(),
        ];
    }
}
