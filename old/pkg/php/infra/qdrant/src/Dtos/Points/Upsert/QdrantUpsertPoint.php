<?php

namespace Init\Qdrant\Dtos\Points\Upsert;

use Spatie\LaravelData\Data;

class QdrantUpsertPoint extends Data
{
    /**
     * @param array<float> $vector
     * @param null|array $payload
     */
    public function __construct(
        public readonly string $id,
        public array $vector,
        public ?array $payload = null,
    ) {}

    public static function new(string $id, array $vector, ?array $payload = null): self
    {
        return self::from([
            'id' => $id,
            'vector' => $vector,
            'payload' => $payload,
        ]);
    }

    public function toArray(): array
    {
        $data = ['id' => $this->id, 'vector' => $this->vector];

        if ($this->payload !== null) {
            $data['payload'] = $this->payload;
        }

        return $data;
    }
}
