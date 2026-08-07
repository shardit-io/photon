<?php

namespace Init\Qdrant\Dtos\Points\Scroll;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantScrollPointsResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public ?QdrantScrollPointsResponseResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result) && $result !== null) {
            throw new InvalidArgumentException('Result must be array, but given: ' . gettype($result));
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: $result !== null ? QdrantScrollPointsResponseResult::fromArray($result) : null,
        );
    }
}

class QdrantScrollPointsResponseResult extends Data
{
    public function __construct(
        public readonly array $points,
        public readonly string|int|null $next_page_offset,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            points: (array) ($data['points'] ?? []),
            next_page_offset: $data['next_page_offset'] ?? null,
        );
    }
}
