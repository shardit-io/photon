<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Collection;
use Init\Qdrant\Client\Qdrant;
use Init\Qdrant\Dtos\Search\Query\QdrantResultPoint;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Init\VectorIndexing\Support\QdrantPayloadFilterFactory;
use Init\VectorIndexing\Support\VectorIndexingConfig;

class SearchVectorIndexAction
{
    public function __construct(
        private readonly Qdrant $qdrant,
        private readonly GenerateEmbeddingsAction $generateEmbeddings,
        private readonly VectorIndexingConfig $config,
        private readonly VectorIndexRegistry $indexes,
        private readonly QdrantPayloadFilterFactory $filterFactory,
    ) {}

    /**
     * @param array<string, scalar|null> $filters
     * @return Collection<int, mixed>
     */
    public function execute(string $indexKey, string $query, array $filters = [], ?int $limit = null): Collection
    {
        $embedding = $this->generateEmbeddings->execute([$query])[0] ?? null;

        if (! is_array($embedding) || $embedding === []) {
            return collect();
        }

        $index = $this->indexes->get($indexKey);
        $body = [
            'query' => $embedding,
            'using' => $this->config->vectorName(),
            'limit' => $limit ?? $this->config->defaultSearchLimit(),
            'with_payload' => true,
        ];

        $filter = $this->filterFactory->make($filters);
        if ($filter !== null) {
            $body['filter'] = $filter;
        }

        $points = $this->qdrant
            ->queryPoints($index->collection(), $body)
            ->result
            ->points;

        return $this->hydrateResults($indexKey, $points);
    }

    /**
     * @param array<int, QdrantResultPoint> $points
     * @return Collection<int, mixed>
     */
    private function hydrateResults(string $indexKey, array $points): Collection
    {
        $ids = array_values(array_filter(array_map(
            static fn (QdrantResultPoint $point): ?string => is_string($point->id) || is_int($point->id) ? (string) $point->id : null,
            $points,
        ), static fn (?string $id): bool => $id !== null));

        if ($ids === []) {
            return collect();
        }

        $models = $this->indexes->get($indexKey)->hydrateSearchResults($ids);
        $ordered = collect();

        foreach ($points as $point) {
            $pointId = is_string($point->id) || is_int($point->id) ? (string) $point->id : null;
            if ($pointId === null) {
                continue;
            }

            $model = $models->get($pointId);
            if ($model === null) {
                continue;
            }

            if (is_object($model) && method_exists($model, 'setAttribute')) {
                $model->setAttribute('vector_index_score', $point->score);
                $model->setAttribute('vector_index_payload', $point->payload);
            }

            $ordered->push($model);
        }

        return $ordered;
    }
}
