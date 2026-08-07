<?php

namespace Init\Qdrant\Dtos\Collection\CheckExists;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class CheckCollectionExistsResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public CheckCollectionExistsResponseResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for CheckCollectionExistsResponse');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: CheckCollectionExistsResponseResult::fromArray($result),
        );
    }
}

class CheckCollectionExistsResponseResult extends Data
{
    public function __construct(
        public readonly bool $exists,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            exists: (bool) ($data['exists'] ?? false),
        );
    }
}
