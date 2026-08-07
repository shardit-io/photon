<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

interface RebuildDefinition
{
    public function type(): string;

    public function sourceTarget(): string;

    /**
     * @return list<string>
     */
    public function supportedTargets(): array;

    public function currentLiveTarget(): string;

    public function prepare(string $target): void;

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult;

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult;

    public function swap(string $fromTarget, string $toTarget): void;

    /**
     * @return list<SnapshotValidationMismatch>
     */
    public function validateSnapshots(int $limit): array;
}
