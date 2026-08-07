<?php

namespace Init\VectorIndexing\Actions;

use Init\VectorIndexing\Support\VectorIndexingConfig;
use Laravel\Ai\Embeddings;

class GenerateEmbeddingsAction
{
    public function __construct(
        private readonly VectorIndexingConfig $config,
    ) {}

    /**
     * @param array<int, string> $inputs
     * @return array<int, array<int, float>>
     */
    public function execute(array $inputs): array
    {
        if ($inputs === []) {
            return [];
        }

        $request = Embeddings::for(array_values($inputs))
            ->dimensions($this->config->dimensions());

        if ($this->config->cacheEnabled()) {
            $cacheSeconds = $this->config->cacheSeconds();
            $request = $cacheSeconds === null
                ? $request->cache()
                : $request->cache(seconds: $cacheSeconds);
        }

        $response = $request->generate(
            $this->config->provider(),
            $this->config->model(),
        );

        return $response->embeddings;
    }
}
