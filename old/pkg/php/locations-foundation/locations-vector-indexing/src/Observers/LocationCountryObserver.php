<?php

namespace Init\LocationsVectorIndexing\Observers;

use Illuminate\Support\Facades\DB;
use Init\Locations\Models\LocationCountry;
use Init\LocationsVectorIndexing\Indexes\LocationCountryVectorIndex;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

class LocationCountryObserver
{
    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
    ) {}

    public function saved(LocationCountry $country): void
    {
        DB::afterCommit(function () use ($country): void {
            $this->enqueueSync->enqueue(
                LocationCountryVectorIndex::KEY,
                (string) $country->getKey(),
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }

    public function deleted(LocationCountry $country): void
    {
        DB::afterCommit(function () use ($country): void {
            $this->enqueueSync->enqueue(
                LocationCountryVectorIndex::KEY,
                (string) $country->getKey(),
                VectorIndexSyncOperation::DELETE,
            );
        });
    }
}
