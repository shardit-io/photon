<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;

final class DraftAwareProjectionRegistry
{
    /** @var array<string, DraftAwareProjectionDefinition> */
    private array $definitions = [];

    /** @var array<string, ReleasePreviewDefinition> */
    private array $releasePreviewDefinitions = [];

    /**
     * @param  class-string  $projectionClass
     * @param  array<string, string>|null  $draftColumns
     */
    public function register(
        string $aggregateType,
        string $projectionClass,
        string $table,
        string $primaryKey = 'id',
        string $currentVersionColumn = 'current_aggregate_version',
        ?array $draftColumns = null,
    ): void {
        $this->definitions[$aggregateType] = new DraftAwareProjectionDefinition(
            aggregateType: $aggregateType,
            projectionClass: $projectionClass,
            table: $table,
            primaryKey: $primaryKey,
            currentVersionColumn: $currentVersionColumn,
            draftColumns: $draftColumns ?? [
                'payload' => 'draft_payload',
                'aggregate_version' => 'draft_aggregate_version',
                'base_event_id' => 'draft_base_event_id',
                'stale_since' => 'draft_stale_since',
            ],
        );
    }

    public function for(string $aggregateType): ?DraftAwareProjectionDefinition
    {
        return $this->definitions[$aggregateType] ?? null;
    }

    /**
     * @param  class-string<ReleasePreviewDriver>|null  $driverClass
     */
    public function registerReleasePreview(
        string $aggregateType,
        string $payloadColumn = 'release_payload',
        string $aggregateVersionColumn = 'release_aggregate_version',
        ?string $driverClass = null,
    ): void {
        if ($driverClass === null && is_a($payloadColumn, ReleasePreviewDriver::class, true)) {
            $driverClass = $payloadColumn;
            $payloadColumn = 'release_payload';
            $aggregateVersionColumn = 'release_aggregate_version';
        }

        if ($driverClass === null || ! is_a($driverClass, ReleasePreviewDriver::class, true)) {
            throw new \InvalidArgumentException(sprintf(
                'Release preview driver for aggregate [%s] must implement [%s].',
                $aggregateType,
                ReleasePreviewDriver::class,
            ));
        }

        $this->releasePreviewDefinitions[$aggregateType] = new ReleasePreviewDefinition(
            aggregateType: $aggregateType,
            payloadColumn: $payloadColumn,
            aggregateVersionColumn: $aggregateVersionColumn,
            driverClass: $driverClass,
        );
    }

    public function releasePreviewFor(string $aggregateType): ?ReleasePreviewDefinition
    {
        return $this->releasePreviewDefinitions[$aggregateType] ?? null;
    }

    /**
     * @return array<string, DraftAwareProjectionDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }
}
