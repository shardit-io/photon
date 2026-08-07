<?php

namespace Init\PublicationVectorIndexing\Actions;

use Illuminate\Support\Collection;
use Init\PublicationVectorIndexing\Indexes\PublicationVectorIndex;
use Init\VectorIndexing\Actions\SearchVectorIndexAction;

class SearchPublicationsAction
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
            PublicationVectorIndex::KEY,
            $query,
            $filters,
            $limit,
        );
    }
}
