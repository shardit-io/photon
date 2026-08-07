<?php

namespace Init\Qdrant\Dtos\Collection\ListCollections;

use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class ListCollectionsResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public ListCollectionsResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for list collections response');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: ListCollectionsResult::fromArray($result),
        );
    }
}

class ListCollectionsResult extends Data
{
    /**
     * @param array<QdrantCollectionName> $collections
     */
    public function __construct(
        public array $collections,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            collections: array_map(
                static fn (array $collection): QdrantCollectionName => QdrantCollectionName::fromArray($collection),
                $data['collections'] ?? [],
            ),
        );
    }
}

class QdrantCollectionName extends Data
{
    public function __construct(
        public string $name,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
        );
    }
}
