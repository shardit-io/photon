<?php

namespace Init\Qdrant\Dtos\Collection\GetCollection;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;

class GetCollectionResponse extends QdrantResponse
{
    /**
     * @param array<string, mixed> $result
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
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for get collection response');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: $result,
        );
    }
}
