<?php

namespace Init\LocationsVectorIndexing\Actions;

use Illuminate\Support\Collection;
use Init\LocationsVectorIndexing\Indexes\LocationVectorIndex;
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

class SearchLocationsAction
{
    public function __construct(
        private readonly SearchVectorIndexAction $search,
    ) {}

    /**
     * @param array<string, scalar|null> $filters
     * @return Collection<int, mixed>
     */
    public function execute(string $query, array $filters = [], ?int $limit = null): Collection
    {
        return $this->search->execute(
            LocationVectorIndex::KEY,
            $query,
            array_merge([
                'is_searchable' => true,
                'is_active' => true,
            ], $filters),
            $limit,
        );
    }
}
