<?php

namespace Init\VectorIndexing\Indexes;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Contracts\VectorIndex;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;
use Init\VectorIndexing\ValueObjects\VectorDocument;

abstract class AbstractEloquentVectorIndex implements VectorIndex
{
    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
    ) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    abstract protected function buildText(Model $model): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function buildPayload(Model $model): array;

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array
    {
        return [];
    }

    public function loadDocuments(array $ids): Collection
    {
        $ids = $this->normalizeIds($ids);

        if ($ids === []) {
            return collect();
        }

        return $this->documentQuery($ids)
            ->get()
            ->map(fn (Model $model): VectorDocument => new VectorDocument(
                id: $this->documentId($model),
                text: $this->buildText($model),
                payload: $this->buildPayload($model),
                sourceUpdatedAt: $this->sourceUpdatedAt($model),
            ));
    }

    public function hydrateSearchResults(array $ids): Collection
    {
        $ids = $this->normalizeIds($ids);

        if ($ids === []) {
            return collect();
        }

        return $this->hydrateQuery($ids)
            ->get()
            ->keyBy(fn (Model $model): string => $this->documentId($model));
    }

    public function scan(int $limit): int
    {
        $limit = max(1, $limit);

        return $this->queueChanged($limit) + $this->queueDeleted($limit);
    }

    public function chunkDocumentIds(int $chunkSize, callable $callback): void
    {
        $this->newQuery()
            ->orderBy($this->idColumn())
            ->chunk($chunkSize, function (Collection $models) use ($callback): void {
                $callback($models->map(fn (Model $model): string => $this->documentId($model))->all());
            });
    }

    protected function newQuery(): Builder
    {
        $class = $this->modelClass();

        return $class::query();
    }

    /**
     * @param array<int, string> $ids
     */
    protected function documentQuery(array $ids): Builder
    {
        return $this->newQuery()->whereIn($this->idColumn(), $ids);
    }

    /**
     * @param array<int, string> $ids
     */
    protected function hydrateQuery(array $ids): Builder
    {
        return $this->newQuery()->whereIn($this->idColumn(), $ids);
    }

    protected function idColumn(): string
    {
        return $this->newModel()->getKeyName();
    }

    protected function sourceTable(): string
    {
        return $this->newModel()->getTable();
    }

    protected function sourceUpdatedAtColumn(): string
    {
        return $this->newModel()->getUpdatedAtColumn() ?? 'updated_at';
    }

    protected function documentId(Model $model): string
    {
        return (string) $model->getKey();
    }

    protected function sourceUpdatedAt(Model $model): ?DateTimeInterface
    {
        $value = $model->getAttribute($this->sourceUpdatedAtColumn());

        return $value instanceof DateTimeInterface ? $value : null;
    }

    /**
     * @param array<int, string> $ids
     * @return array<int, string>
     */
    protected function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $value): ?string => filled($value) ? (string) $value : null, $ids),
            static fn (?string $value): bool => $value !== null,
        )));
    }

    private function newModel(): Model
    {
        $class = $this->modelClass();

        return new $class();
    }

    private function queueChanged(int $limit): int
    {
        $idColumn = $this->idColumn();
        $updatedAtColumn = $this->sourceUpdatedAtColumn();
        $sourceIdExpression = $this->castColumnToString('source.' . $idColumn);

        $ids = array_values(array_filter(array_map(
            static fn (mixed $value): ?string => filled($value) ? (string) $value : null,
            DB::table($this->sourceTable() . ' as source')
                ->leftJoin('vector_index_states as state', function ($join) use ($sourceIdExpression): void {
                    $join
                        ->whereRaw('state.subject_id = ' . $sourceIdExpression)
                        ->where('state.index_key', '=', $this->key());
                })
                ->where(function ($query) use ($updatedAtColumn): void {
                    $query
                        ->whereNull('state.id')
                        ->orWhereNull('state.source_updated_at')
                        ->orWhereColumn('state.source_updated_at', '<', 'source.' . $updatedAtColumn);
                })
                ->orderBy('source.' . $updatedAtColumn)
                ->orderBy('source.' . $idColumn)
                ->limit($limit)
                ->pluck('source.' . $idColumn)
                ->all(),
        ), static fn (?string $value): bool => $value !== null));

        return $this->enqueueSync->enqueueMany(
            $this->key(),
            $ids,
            VectorIndexSyncOperation::UPSERT,
        );
    }

    private function queueDeleted(int $limit): int
    {
        $idColumn = $this->idColumn();
        $sourceIdExpression = $this->castColumnToString('source.' . $idColumn);

        $ids = array_values(array_filter(array_map(
            static fn (mixed $value): ?string => filled($value) ? (string) $value : null,
            DB::table('vector_index_states as state')
                ->leftJoin($this->sourceTable() . ' as source', function ($join) use ($sourceIdExpression): void {
                    $join->whereRaw($sourceIdExpression . ' = state.subject_id');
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
            VectorIndexSyncOperation::DELETE,
        );
    }

    private function castColumnToString(string $qualifiedColumn): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql', 'sqlite' => sprintf('CAST(%s AS text)', $qualifiedColumn),
            'sqlsrv' => sprintf('CAST(%s AS nvarchar(4000))', $qualifiedColumn),
            default => sprintf('CAST(%s AS char)', $qualifiedColumn),
        };
    }
}
