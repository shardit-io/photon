<?php

namespace Init\VectorIndexing\Actions;

use Init\Qdrant\Client\Qdrant;
use Init\Qdrant\Dtos\Collection\Create\CreateCollectionParams;
use Init\Qdrant\Dtos\Collection\Create\VectorParams;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Init\VectorIndexing\Support\VectorIndexingConfig;

class CreateVectorIndexCollectionsAction
{
    public function __construct(
        private readonly Qdrant $qdrant,
        private readonly VectorIndexingConfig $config,
        private readonly VectorIndexRegistry $indexes,
    ) {}

    /**
     * @param array<int, string>|null $indexKeys
     * @return array<string, string>
     */
    public function execute(?array $indexKeys = null, bool $recreate = false): array
    {
        $params = CreateCollectionParams::new([
            VectorParams::new(
                $this->config->vectorName(),
                $this->config->dimensions(),
                $this->config->distance(),
            ),
        ]);

        $results = [];

        foreach ($this->resolveIndexKeys($indexKeys) as $indexKey) {
            $index = $this->indexes->get($indexKey);

            if ($recreate && $this->qdrant->checkCollectionExists($index->collection())->result->exists) {
                $this->qdrant->deleteCollection($index->collection());
            }

            $this->qdrant->ensureCollection($index->collection(), $params);

            $payloadIndexes = $index->payloadIndexes();
            if ($payloadIndexes !== []) {
                $this->qdrant->createPayloadIndexes($index->collection(), $payloadIndexes);
            }

            $results[$index->key()] = $index->collection();
        }

        return $results;
    }

    /**
     * @param array<int, string>|null $indexKeys
     * @return array<int, string>
     */
    private function resolveIndexKeys(?array $indexKeys): array
    {
        $indexKeys = array_values(array_unique(array_filter(
            $indexKeys ?? [],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        return $indexKeys === [] ? $this->indexes->keys() : $indexKeys;
    }
}
