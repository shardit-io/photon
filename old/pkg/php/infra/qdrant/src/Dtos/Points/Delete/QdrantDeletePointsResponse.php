<?php

namespace Init\Qdrant\Dtos\Points\Delete;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantDeletePointsResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public QdrantDeletePointsResponseResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for QdrantDeletePointsResponse');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: QdrantDeletePointsResponseResult::fromArray($result),
        );
    }
}

class QdrantDeletePointsResponseResult extends Data
{
    public function __construct(
        public readonly string $status,
        public readonly int $operation_id,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            status: (string) ($data['status'] ?? ''),
            operation_id: (int) ($data['operation_id'] ?? 0),
        );
    }
}
