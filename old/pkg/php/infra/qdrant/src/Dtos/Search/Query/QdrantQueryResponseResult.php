<?php

namespace Init\Qdrant\Dtos\Search\Query;

use Spatie\LaravelData\Data;

class QdrantQueryResponseResult extends Data
{
    /**
     * @param array<QdrantResultPoint> $points
     */
    public function __construct(
        public array $points,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            points: array_map(
                static fn (array $pointData): QdrantResultPoint => QdrantResultPoint::fromArray($pointData),
                $data['points'] ?? [],
            ),
        );
    }
}
