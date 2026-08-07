<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

interface BlobStorage
{
    public function stageUpload(TemporaryUploadedFile $file, ?string $context = null, ?string $uploadedBy = null): StagedBlobReference;

    public function finalizeStagedBlob(
        StagedBlobReference $reference,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        string $field,
        string $eventId,
        ?string $targetKey = null,
    ): PermanentBlobReference;

    public function deleteStagedBlob(StagedBlobReference|string $reference): void;
    /** @param array<StagedBlobReference|string> $references */
    public function deleteStagedBlobs(array $references): void;

    public function stagedUrl(StagedBlobReference $reference): string;

    public function publicUrl(PermanentBlobReference|string $reference): string;
}
