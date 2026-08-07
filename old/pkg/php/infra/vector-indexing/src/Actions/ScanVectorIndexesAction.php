<?php

namespace Init\VectorIndexing\Actions;

use Init\VectorIndexing\Registry\VectorIndexRegistry;

class ScanVectorIndexesAction
{
    public function __construct(
        private readonly VectorIndexRegistry $indexes,
    ) {}

    /**
     * @param array<int, string>|null $indexKeys
     */
    public function execute(?array $indexKeys = null, ?int $limit = null): int
    {
        $queued = 0;
        $limit = max(1, $limit ?? 1000);

        foreach ($this->resolveIndexKeys($indexKeys) as $indexKey) {
            $queued += $this->indexes->get($indexKey)->scan($limit);
        }

        return $queued;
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
