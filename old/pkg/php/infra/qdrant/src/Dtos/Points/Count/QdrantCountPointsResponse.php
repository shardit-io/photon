<?php

namespace Init\Qdrant\Dtos\Points\Count;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantCountPointsResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public QdrantCountPointsResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for count points response');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: QdrantCountPointsResult::fromArray($result),
        );
    }
}

class QdrantCountPointsResult extends Data
{
    public function __construct(
        public int $count,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            count: (int) ($data['count'] ?? 0),
        );
    }
}
