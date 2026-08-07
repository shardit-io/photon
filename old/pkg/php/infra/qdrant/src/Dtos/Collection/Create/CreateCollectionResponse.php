<?php

namespace Init\Qdrant\Dtos\Collection\Create;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;

class CreateCollectionResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public bool $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: (bool) ($data['result'] ?? false),
        );
    }
}
