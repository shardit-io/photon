<?php

namespace Init\TaxonomyVectorIndexing\Actions;

use Illuminate\Support\Collection;
use Init\TaxonomyVectorIndexing\Indexes\TaxonomyTermVectorIndex;
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

class SearchTaxonomyTermsAction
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
            TaxonomyTermVectorIndex::KEY,
            $query,
            $filters,
            $limit,
        );
    }
}
