<?php

namespace Init\Qdrant\Dtos\Search\BatchQuery;

use Init\Qdrant\Dtos\Search\Query\QdrantQueryResponseResult;
use Init\Qdrant\Dtos\Shared\QdrantResponse;
use Init\Qdrant\Dtos\Shared\UsageDto;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class QdrantBatchQueryResponse extends QdrantResponse
{
    public function __construct(
        string|array|null $status,
        ?float $time,
        ?UsageDto $usage,
        public QdrantBatchQueryResponseResult $result,
    ) {
        parent::__construct($status, $time, $usage);
    }

    public static function fromArray(array $data): static
    {
        $result = $data['result'] ?? null;
        if (!is_array($result)) {
            throw new InvalidArgumentException('Invalid result data for batch query response');
        }

        return new static(
            status: $data['status'] ?? null,
            time: isset($data['time']) ? (float) $data['time'] : null,
            usage: isset($data['usage']) && is_array($data['usage']) ? UsageDto::fromArray($data['usage']) : null,
            result: QdrantBatchQueryResponseResult::fromArray($result),
        );
    }

    public function getResult(int $idx): ?QdrantQueryResponseResult
    {
        return $this->result->results[$idx] ?? null;
    }
}

class QdrantBatchQueryResponseResult extends Data
{
    /**
     * @param array<QdrantQueryResponseResult> $results
     */
    public function __construct(
        public array $results,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            results: array_map(
                static fn (array $result): QdrantQueryResponseResult => QdrantQueryResponseResult::fromArray($result),
                $data,
            ),
        );
    }

    /**
     * @return array<int, \Init\Qdrant\Dtos\Search\Query\QdrantResultPoint>
     */
    public function unique(): array
    {
        $uniqResults = [];
        if ($this->results === []) {
            return [];
        }

        foreach ($this->results as $res) {
            foreach ($res->points as $point) {
                $exists = $uniqResults[$point->id] ?? null;
                if ($exists === null || $exists->score < $point->score) {
                    $uniqResults[$point->id] = $point;
                }
            }
        }

        return array_values($uniqResults);
    }
}
