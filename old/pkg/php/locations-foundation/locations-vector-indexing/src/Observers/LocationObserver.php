<?php

namespace Init\LocationsVectorIndexing\Observers;

use Illuminate\Support\Facades\DB;
use Init\Locations\Models\Location;
use Init\LocationsVectorIndexing\Indexes\LocationVectorIndex;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

class LocationObserver
{
    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
    ) {}

    public function saved(Location $location): void
    {
        DB::afterCommit(function () use ($location): void {
            $this->enqueueSync->enqueue(
                LocationVectorIndex::KEY,
                (string) $location->getKey(),
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }

    public function deleting(Location $location): void
    {
        $location->setAttribute(
            '__vector_indexing_child_ids',
            Location::query()
                ->where('parent_id', $location->getKey())
                ->pluck('id')
                ->map(static fn (mixed $value): string => (string) $value)
                ->all(),
        );
    }

    public function deleted(Location $location): void
    {
        /** @var array<int, string> $childIds */
        $childIds = array_values(array_filter(
            $location->getAttribute('__vector_indexing_child_ids') ?? [],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));

        DB::afterCommit(function () use ($location, $childIds): void {
            $this->enqueueSync->enqueue(
                LocationVectorIndex::KEY,
                (string) $location->getKey(),
                VectorIndexSyncOperation::DELETE,
            );

            $this->enqueueSync->enqueueMany(
                LocationVectorIndex::KEY,
                $childIds,
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }
}
