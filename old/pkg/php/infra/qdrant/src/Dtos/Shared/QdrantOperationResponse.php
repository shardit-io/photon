<?php

namespace Init\Qdrant\Dtos\Shared;

use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantOperationResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public QdrantOperationResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for Qdrant operation response');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: QdrantOperationResult::fromArray($result),
        );
    }
}

class QdrantOperationResult extends Data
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
