<?php

namespace Init\LocationsVectorIndexing\Indexes;

use Illuminate\Database\Eloquent\Model;
use Init\Locations\Models\LocationCountry;
use Init\LocationsVectorIndexing\Support\LocationsVectorIndexingConfig;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Indexes\AbstractEloquentVectorIndex;

class LocationCountryVectorIndex extends AbstractEloquentVectorIndex
{
    public const KEY = 'location_countries';

    public function __construct(
        EnqueueVectorIndexSyncAction $enqueueSync,
        private readonly LocationsVectorIndexingConfig $config,
    ) {
        parent::__construct($enqueueSync);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function collection(): string
    {
        return $this->config->countriesCollection();
    }

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array
    {
        return [
            PayloadFieldIndex::new('entity_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('code', PayloadFieldIndexSchema::KEYWORD),
        ];
    }

    protected function modelClass(): string
    {
        return LocationCountry::class;
    }

    protected function buildText(Model $model): string
    {
        /** @var LocationCountry $model */
        $parts = array_values(array_filter([
            'country',
            $model->name,
            $model->native_name,
            $model->code,
        ], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        return implode("\n", $parts);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Model $model): array
    {
        /** @var LocationCountry $model */
        return [
            'entity_type' => 'country',
            'entity_id' => (string) $model->getKey(),
            'code' => $model->code,
            'name' => $model->name,
            'native_name' => $model->native_name,
            'meta' => [
                'code' => $model->code,
            ],
        ];
    }
}
