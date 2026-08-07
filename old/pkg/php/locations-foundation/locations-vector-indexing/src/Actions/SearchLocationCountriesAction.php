<?php

namespace Init\LocationsVectorIndexing\Actions;

use Illuminate\Support\Collection;
use Init\LocationsVectorIndexing\Indexes\LocationCountryVectorIndex;
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

class SearchLocationCountriesAction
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
            LocationCountryVectorIndex::KEY,
            $query,
            $filters,
            $limit,
        );
    }
}
