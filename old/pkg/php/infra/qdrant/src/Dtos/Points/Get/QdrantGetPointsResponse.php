<?php

namespace Init\Qdrant\Dtos\Points\Get;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;

class QdrantGetPointsResponse extends QdrantResponse
{
    /**
     * @param array<QdrantRetrievedPoint> $result
     */
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public array $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? [];
        if (!is_array($result)) {
            $result = [];
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: array_map(
                static fn (array $point): QdrantRetrievedPoint => QdrantRetrievedPoint::fromArray($point),
                $result,
            ),
        );
    }
}
