<?php

namespace Init\TaxonomyVectorIndexing\Indexes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\TaxonomyVectorIndexing\Support\TaxonomyVectorIndexingConfig;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Indexes\AbstractEloquentVectorIndex;

class TaxonomyTermVectorIndex extends AbstractEloquentVectorIndex
{
    public const KEY = 'taxonomy_terms';

    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
        private readonly TaxonomyVectorIndexingConfig $config,
    ) {
        parent::__construct($enqueueSync);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function collection(): string
    {
        return $this->config->termsCollection();
    }

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array
    {
        return [
            PayloadFieldIndex::new('entity_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('taxonomy_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('parent_id', PayloadFieldIndexSchema::UUID),
            PayloadFieldIndex::new('slug', PayloadFieldIndexSchema::KEYWORD),
            PayloadFieldIndex::new('is_root', PayloadFieldIndexSchema::BOOL),
        ];
    }

    protected function modelClass(): string
    {
        return TaxonomyTerm::class;
    }

    public function scan(int $limit): int
    {
        $limit = max(1, $limit);

        return $this->queueChanged($limit) + $this->queueDeleted($limit);
    }

    /**
     * @param array<int, string> $ids
     */
    protected function documentQuery(array $ids): Builder
    {
        return parent::documentQuery($ids)
            ->withTranslation()
            ->with([
            'ancestors' => static fn ($query) => $query
                ->withTranslation()
                ->defaultOrder(),
            'children' => static fn ($query) => $query
                ->withTranslation()
                ->orderByTranslation('name')
                ->orderBy('id'),
            ]);
    }

    /**
     * @param array<int, string> $ids
     */
    protected function hydrateQuery(array $ids): Builder
    {
        return parent::hydrateQuery($ids)
            ->withTranslation()
            ->with([
            'parent' => static fn ($query) => $query->withTranslation(),
            'ancestors' => static fn ($query) => $query
                ->withTranslation()
                ->defaultOrder(),
            ]);
    }

    protected function buildText(Model $model): string
    {
        /** @var TaxonomyTerm $model */
        $parts = array_values(array_filter([
            $this->fullPath($model),
            $this->normalizeText($model->name),
            $this->clipText($model->description, $this->config->termDescriptionClip()),
            $this->clipText($this->childrenNames($model), $this->config->termChildrenNamesClip()),
        ], static fn (?string $value): bool => $value !== null && $value !== ''));

        return implode("\n", $parts);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Model $model): array
    {
        /** @var TaxonomyTerm $model */
        return [
            'entity_type' => 'taxonomy_term',
            'entity_id' => (string) $model->getKey(),
            'taxonomy_id' => $model->taxonomy_id,
            'parent_id' => $model->parent_id,
            'slug' => $model->slug,
            'name' => $model->name,
            'full_path' => $this->fullPath($model),
            'is_root' => $model->parent_id === null,
        ];
    }

    private function fullPath(TaxonomyTerm $term): string
    {
        $ancestorNames = $this->ancestorNames($term);
        $currentName = $this->normalizeText($term->name);

        if ($currentName !== '') {
            $ancestorNames[] = $currentName;
        }

        return implode(' — ', $ancestorNames);
    }

    /**
     * @return array<int, string>
     */
    private function ancestorNames(TaxonomyTerm $term): array
    {
        $ancestors = $term->relationLoaded('ancestors')
            ? $term->ancestors
            : $term->ancestors()->withTranslation()->defaultOrder()->get();

        return $ancestors
            ->map(static fn (TaxonomyTerm $ancestor): string => trim((string) $ancestor->name))
            ->filter(static fn (string $value): bool => $value !== '')
            ->values()
            ->all();
    }

    private function childrenNames(TaxonomyTerm $term): string
    {
        $children = $term->relationLoaded('children')
            ? $term->children
            : $term->children()
                ->withTranslation()
                ->orderByTranslation('name')
                ->orderBy('id')
                ->get();

        return $children
            ->map(static fn (TaxonomyTerm $child): string => trim((string) $child->name))
            ->filter(static fn (string $value): bool => $value !== '')
            ->values()
            ->implode("\n");
    }

    private function normalizeText(?string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));

        return $value === null ? '' : $value;
    }

    private function clipText(?string $value, int $limit): string
    {
        if ($limit <= 0) {
            return '';
        }

        $value = $this->normalizeText($value);

        if ($value === '') {
            return '';
        }

        return Str::limit($value, $limit, '');
    }

    private function queueChanged(int $limit): int
    {
        $idColumn = $this->idColumn();
        $updatedAtColumn = $this->sourceUpdatedAtColumn();

        $ids = array_values(array_filter(array_map(
            static fn (mixed $value): ?string => filled($value) ? (string) $value : null,
            DB::table($this->sourceTable() . ' as source')
                ->selectRaw('CAST(source.' . $idColumn . ' AS text) as source_id_text')
                ->leftJoin('vector_index_states as state', function ($join) use ($idColumn): void {
                    $join
                        ->whereRaw('state.subject_id = CAST(source.' . $idColumn . ' AS text)')
                        ->where('state.index_key', '=', $this->key());
                })
                ->where(function ($query) use ($updatedAtColumn): void {
                    $query
                        ->whereNull('state.id')
                        ->orWhereNull('state.source_updated_at')
                        ->orWhereColumn('state.source_updated_at', '<', 'source.' . $updatedAtColumn);
                })
                ->orderBy('source.' . $updatedAtColumn)
                ->orderByRaw('CAST(source.' . $idColumn . ' AS text)')
                ->limit($limit)
                ->pluck('source_id_text')
                ->all(),
        ), static fn (?string $value): bool => $value !== null));

        return $this->enqueueSync->enqueueMany(
            $this->key(),
            $ids,
            \Init\VectorIndexing\Enums\VectorIndexSyncOperation::UPSERT,
        );
    }

    private function queueDeleted(int $limit): int
    {
        $idColumn = $this->idColumn();

        $ids = array_values(array_filter(array_map(
            static fn (mixed $value): ?string => filled($value) ? (string) $value : null,
            DB::table('vector_index_states as state')
                ->leftJoin($this->sourceTable() . ' as source', function ($join) use ($idColumn): void {
                    $join->whereRaw('CAST(source.' . $idColumn . ' AS text) = state.subject_id');
                })
                ->where('state.index_key', $this->key())
                ->whereNull('source.' . $idColumn)
                ->orderBy('state.updated_at')
                ->orderBy('state.subject_id')
                ->limit($limit)
                ->pluck('state.subject_id')
                ->all(),
        ), static fn (?string $value): bool => $value !== null));

        return $this->enqueueSync->enqueueMany(
            $this->key(),
            $ids,
            \Init\VectorIndexing\Enums\VectorIndexSyncOperation::DELETE,
        );
    }
}
