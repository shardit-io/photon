<?php

namespace Init\Qdrant\Dtos\Search\Query;

use Spatie\LaravelData\Data;

class QdrantResultPoint extends Data
{
    public function __construct(
        public readonly string|int|null $id,
        public readonly int $version,
        public readonly float $score,
        public readonly ?array $payload,
        public readonly ?array $vector,
        public readonly mixed $shard_key,
        public readonly mixed $order_value,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? null,
            version: (int) ($data['version'] ?? 0),
            score: (float) ($data['score'] ?? 0.0),
            payload: $data['payload'] ?? null,
            vector: $data['vector'] ?? null,
            shard_key: $data['shard_key'] ?? null,
            order_value: $data['order_value'] ?? null,
        );
    }
}
