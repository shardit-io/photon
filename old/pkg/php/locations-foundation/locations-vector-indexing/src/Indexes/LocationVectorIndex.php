<?php

namespace Init\LocationsVectorIndexing\Indexes;

use Illuminate\Database\Eloquent\Model;
use Init\Locations\Models\Location;
use Init\LocationsVectorIndexing\Support\LocationsVectorIndexingConfig;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Indexes\AbstractEloquentVectorIndex;

class LocationVectorIndex extends AbstractEloquentVectorIndex
{
    public const KEY = 'locations';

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
        return $this->config->locationsCollection();
    }

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array
    {
        return [
            PayloadFieldIndex::new('entity_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('country_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('parent_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('type', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('place_type', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('source', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('is_searchable', PayloadFieldIndexSchema::BOOL),
            PayloadFieldIndex::new('is_active', PayloadFieldIndexSchema::BOOL),
        ];
    }

    protected function modelClass(): string
    {
        return Location::class;
    }

    protected function buildText(Model $model): string
    {
        /** @var Location $model */
        $parts = array_values(array_filter([
            'location',
            $model->name,
            $model->native_name,
            $model->type,
            $model->place_type,
            $model->slug,
            $model->source,
        ], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        return implode("\n", $parts);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Model $model): array
    {
        /** @var Location $model */
        return [
            'entity_type' => 'location',
            'entity_id' => (string) $model->getKey(),
            'country_id' => $model->country_id,
            'parent_id' => $model->parent_id,
            'type' => $model->type,
            'place_type' => $model->place_type,
            'source' => $model->source,
            'slug' => $model->slug,
            'name' => $model->name,
            'native_name' => $model->native_name,
            'is_searchable' => (bool) $model->is_searchable,
            'is_active' => (bool) $model->is_active,
            'meta' => array_filter([
                'parent_id' => $model->parent_id,
                'country_id' => $model->country_id,
                'admin_level' => $model->admin_level,
                'center_lat' => $model->center_lat === null ? null : (float) $model->center_lat,
                'center_lng' => $model->center_lng === null ? null : (float) $model->center_lng,
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }
}
