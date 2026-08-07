<?php

namespace Init\Qdrant\Dtos\Points\Get;

use Spatie\LaravelData\Data;

class QdrantRetrievedPoint extends Data
{
    public function __construct(
        public string|int|null $id,
        public ?array $payload,
        public mixed $vector,
        public mixed $shard_key,
        public mixed $order_value,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? null,
            payload: $data['payload'] ?? null,
            vector: $data['vector'] ?? null,
            shard_key: $data['shard_key'] ?? null,
            order_value: $data['order_value'] ?? null,
        );
    }
}
