<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Archive;

interface ArchiveStorage
{
    /**
     * @param  array<string, mixed>  $archive
     */
    public function writePartitionArchive(string $partitionKey, array $archive): string;

    /**
     * @return array<string, mixed>
     */
    public function readPartitionArchive(string $path): array;

    /**
     * @return array<string, mixed>
     */
    public function readPartitionArchiveManifest(string $path): array;

    public function deletePartitionArchive(string $path): void;

    public function exists(string $path): bool;
}
