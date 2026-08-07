<?php

namespace Init\VectorIndexing\Support;

use Init\Qdrant\Dtos\Collection\Create\Distance;
use InvalidArgumentException;
use Laravel\Ai\Enums\Lab;

class VectorIndexingConfig
{
    public function provider(): Lab
    {
        return match (strtolower((string) config('vector-indexing.embeddings.provider', 'openai'))) {
            'openai' => Lab::OpenAI,
            default => throw new InvalidArgumentException('Unsupported embeddings provider for vector-indexing.'),
        };
    }

    public function model(): string
    {
        return (string) config('vector-indexing.embeddings.model', 'text-embedding-3-small');
    }

    public function dimensions(): int
    {
        return max(1, (int) config('vector-indexing.embeddings.dimensions', 1536));
    }

    public function cacheEnabled(): bool
    {
        return filter_var(
            config('vector-indexing.embeddings.cache', true),
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        ) ?? true;
    }

    public function cacheSeconds(): ?int
    {
        $value = config('vector-indexing.embeddings.cache_seconds');

        if ($value === null || $value === '') {
            return null;
        }

        return max(1, (int) $value);
    }

    public function vectorName(): string
    {
        return (string) config('vector-indexing.qdrant.vector_name', 'content');
    }

    public function distance(): Distance
    {
        return match (strtolower((string) config('vector-indexing.qdrant.distance', 'cosine'))) {
            'cosine' => Distance::COSINE,
            'euclid', 'euclidean' => Distance::EUCLID,
            'dot' => Distance::DOT,
            'manhattan' => Distance::MANHATTAN,
            default => throw new InvalidArgumentException('Unsupported Qdrant distance for vector-indexing.'),
        };
    }

    public function scheduleEnabled(): bool
    {
        $explicit = $this->normalizeNullableBool(
            config('vector-indexing.sync.schedule_enabled'),
        );

        if ($explicit !== null) {
            return $explicit;
        }

        return app()->environment('production');
    }

    public function scanChunk(): int
    {
        return max(1, (int) config('vector-indexing.sync.scan_chunk', 1000));
    }

    public function claimChunk(): int
    {
        return max(1, (int) config('vector-indexing.sync.claim_chunk', 500));
    }

    public function jobChunk(): int
    {
        return max(1, (int) config('vector-indexing.sync.job_chunk', 50));
    }

    public function embeddingChunk(): int
    {
        return max(1, (int) config('vector-indexing.sync.embedding_chunk', 50));
    }

    public function staleReservationSeconds(): int
    {
        return max(60, (int) config('vector-indexing.sync.stale_reservation_seconds', 900));
    }

    public function queueConnection(): ?string
    {
        $value = config('vector-indexing.sync.queue_connection');

        return $value === null || $value === '' ? null : (string) $value;
    }

    public function queue(): ?string
    {
        $value = config('vector-indexing.sync.queue', 'default');

        return $value === null || $value === '' ? null : (string) $value;
    }

    public function batchNamePrefix(): string
    {
        return (string) config('vector-indexing.sync.batch_name_prefix', 'vector-indexing');
    }

    public function defaultSearchLimit(): int
    {
        return max(1, (int) config('vector-indexing.search.default_limit', 10));
    }

    private function normalizeNullableBool(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var(
            $value,
            FILTER_VALIDATE_BOOL,
            FILTER_NULL_ON_FAILURE,
        );
    }
}
