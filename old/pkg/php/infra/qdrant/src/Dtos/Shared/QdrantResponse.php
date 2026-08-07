<?php

namespace Init\Qdrant\Dtos\Shared;

use Spatie\LaravelData\Data;

abstract class QdrantResponse extends Data
{
    public function __construct(
        public string|array|null $status,
        public ?float $time,
        public ?UsageDto $usage = null,
    ) {}

    /**
     * @return array{status:string|array|null,time:float|null,usage:UsageDto|null}
     */
    protected static function baseData(array $data): array
    {
        return [
            'status' => $data['status'] ?? null,
            'time' => isset($data['time']) ? (float) $data['time'] : null,
            'usage' => isset($data['usage']) && is_array($data['usage'])
                ? UsageDto::fromArray($data['usage'])
                : null,
        ];
    }

    public function isOk(): bool
    {
        return $this->status === 'ok';
    }
}
