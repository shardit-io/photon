<?php

namespace Init\TaxonomyVectorIndexing\Observers;

use Illuminate\Support\Facades\DB;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\TaxonomyVectorIndexing\Indexes\TaxonomyTermVectorIndex;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

class TaxonomyTermObserver
{
    /** @var array<string, string|null> */
    private static array $originalParentIds = [];

    /** @var array<string, string|null> */
    private static array $deletedParentIds = [];

    /** @var array<string, array<int, string>> */
    private static array $subtreeIds = [];

    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
    ) {}

    public function saving(TaxonomyTerm $term): void
    {
        if (! $term->exists) {
            return;
        }

        $termKey = (string) $term->getKey();

        if ($term->isDirty('parent_id')) {
            self::$originalParentIds[$termKey] = $this->nullableString($term->getOriginal('parent_id'));
        }
    }

    public function saved(TaxonomyTerm $term): void
    {
        $termKey = (string) $term->getKey();
        $shouldSyncSelf = $term->wasRecentlyCreated || $this->wasOwnDocumentChanged($term);
        $shouldSyncDescendants = $term->wasChanged('name') || $term->wasChanged('parent_id') || $term->wasChanged('taxonomy_id');
        $shouldSyncParents = $term->wasRecentlyCreated || $term->wasChanged('name') || $term->wasChanged('parent_id') || $term->wasChanged('taxonomy_id');

        if (! $shouldSyncSelf && ! $shouldSyncDescendants && ! $shouldSyncParents) {
            return;
        }

        $termId = (string) $term->getKey();
        $parentIds = $shouldSyncParents
            ? $this->normalizeIds([
                self::$originalParentIds[$termKey] ?? null,
                $this->nullableString($term->parent_id),
            ])
            : [];

        unset(self::$originalParentIds[$termKey]);

        DB::afterCommit(function () use ($termId, $shouldSyncSelf, $shouldSyncDescendants, $parentIds): void {
            $upsertIds = $parentIds;

            if ($shouldSyncSelf) {
                $upsertIds[] = $termId;
            }

            if ($shouldSyncDescendants) {
                $upsertIds = array_merge($upsertIds, $this->descendantIds($termId));
            }

            $upsertIds = $this->normalizeIds($upsertIds);
            if ($upsertIds === []) {
                return;
            }

            $this->enqueueSync->enqueueMany(
                TaxonomyTermVectorIndex::KEY,
                $upsertIds,
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }

    public function deleting(TaxonomyTerm $term): void
    {
        $termKey = (string) $term->getKey();

        self::$deletedParentIds[$termKey] = $this->nullableString($term->parent_id);
        self::$subtreeIds[$termKey] = $this->descendantAndSelfIds($term);
    }

    public function deleted(TaxonomyTerm $term): void
    {
        $termKey = (string) $term->getKey();
        $deletedIds = $this->normalizeIds(self::$subtreeIds[$termKey] ?? [$termKey]);
        $parentId = self::$deletedParentIds[$termKey] ?? null;

        unset(self::$subtreeIds[$termKey], self::$deletedParentIds[$termKey]);

        DB::afterCommit(function () use ($deletedIds, $parentId): void {
            if ($deletedIds !== []) {
                $this->enqueueSync->enqueueMany(
                    TaxonomyTermVectorIndex::KEY,
                    $deletedIds,
                    VectorIndexSyncOperation::DELETE,
                );
            }

            if ($parentId !== null && TaxonomyTerm::query()->whereKey($parentId)->exists()) {
                $this->enqueueSync->enqueue(
                    TaxonomyTermVectorIndex::KEY,
                    $parentId,
                    VectorIndexSyncOperation::UPSERT,
                );
            }
        });
    }

    private function wasOwnDocumentChanged(TaxonomyTerm $term): bool
    {
        return $term->wasChanged('name')
            || $term->wasChanged('description')
            || $term->wasChanged('parent_id')
            || $term->wasChanged('slug')
            || $term->wasChanged('taxonomy_id');
    }

    /**
     * @return array<int, string>
     */
    private function descendantIds(string $termId): array
    {
        $term = TaxonomyTerm::query()->find($termId);

        if ($term === null) {
            return [];
        }

        return $this->normalizeIds(
            TaxonomyTerm::query()
                ->where('taxonomy_id', $term->taxonomy_id)
                ->where('_lft', '>', $term->_lft)
                ->where('_rgt', '<', $term->_rgt)
                ->pluck('id')
                ->all(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function descendantAndSelfIds(TaxonomyTerm $term): array
    {
        return $this->normalizeIds(
            TaxonomyTerm::query()
                ->where('taxonomy_id', $term->taxonomy_id)
                ->where('_lft', '>=', $term->_lft)
                ->where('_rgt', '<=', $term->_rgt)
                ->pluck('id')
                ->all(),
        );
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, string>
     */
    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (mixed $value): ?string => $this->nullableString($value), $ids),
            static fn (?string $value): bool => $value !== null,
        )));
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
