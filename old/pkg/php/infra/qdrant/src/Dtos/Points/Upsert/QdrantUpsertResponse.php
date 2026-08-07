<?php

namespace Init\Qdrant\Dtos\Points\Upsert;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantUpsertResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public QdrantUpsertResponseResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Result must be an array but given ' . gettype($result));
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: QdrantUpsertResponseResult::fromArray($result),
        );
    }
}

class QdrantUpsertResponseResult extends Data
{
    public function __construct(
        public string $status,
        public int $operation_id,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            status: (string) ($data['status'] ?? ''),
            operation_id: (int) ($data['operation_id'] ?? 0),
        );
    }
}
