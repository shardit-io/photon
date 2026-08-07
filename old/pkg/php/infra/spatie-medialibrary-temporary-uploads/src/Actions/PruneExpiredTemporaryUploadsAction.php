<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Actions;

use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

class PruneExpiredTemporaryUploadsAction
{
    public function execute(): int
    {
        $count = 0;

        TemporaryUpload::query()
            ->expired()
            ->each(function (TemporaryUpload $temporaryUpload) use (&$count): void {
                $temporaryUpload->clearMediaCollection($temporaryUpload->collectionName());
                $temporaryUpload->delete();
                $count++;
            });

        return $count;
    }
}
