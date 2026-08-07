<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Qdrant\Client\Qdrant;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertPoint;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertResponse;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\TaxonomyVectorIndexing\Indexes\TaxonomyTermVectorIndex;
use Init\VectorIndexing\Actions\ClaimVectorIndexSyncRowsAction;
use Init\VectorIndexing\Actions\GenerateEmbeddingsAction;
use Init\VectorIndexing\Actions\ScanVectorIndexesAction;
use Init\VectorIndexing\Actions\SyncVectorIndexChunkAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

function createTaxonomy(array $attributes = []): Taxonomy
{
    return Taxonomy::query()->create(array_merge([
        'code' => 'taxonomy-' . Str::lower(Str::random(8)),
        'name' => 'Taxonomy ' . Str::random(6),
        'description' => null,
    ], $attributes));
}

function createRootTerm(Taxonomy $taxonomy, array $attributes = []): TaxonomyTerm
{
    return TaxonomyTerm::query()->create(array_merge([
        'taxonomy_id' => $taxonomy->getKey(),
        'name' => 'Root ' . Str::random(6),
        'description' => null,
        'sort_order' => 0,
    ], $attributes));
}

function createChildTerm(Taxonomy $taxonomy, TaxonomyTerm $parent, array $attributes = []): TaxonomyTerm
{
    $term = new TaxonomyTerm(array_merge([
        'taxonomy_id' => $taxonomy->getKey(),
        'name' => 'Term ' . Str::random(6),
        'description' => null,
        'sort_order' => 0,
    ], $attributes));

    $term->appendToNode($parent)->save();

    return $term->refresh();
}

/**
 * @param array<int, TaxonomyTerm> $terms
 */
function markTermsAsSynced(array $terms): void
{
    DB::table('vector_index_states')->delete();
    DB::table('vector_index_syncs')->delete();

    $now = Carbon::now();

    DB::table('vector_index_states')->insert(array_map(
        static fn (TaxonomyTerm $term): array => [
            'id' => Str::uuid()->toString(),
            'index_key' => TaxonomyTermVectorIndex::KEY,
            'subject_id' => (string) $term->getKey(),
            'source_updated_at' => $term->updated_at,
            'synced_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        $terms,
    ));
}

/**
 * @return array<int, array{subject_id:string,operation:string}>
 */
function vectorSyncRows(): array
{
    return DB::table('vector_index_syncs')
        ->orderBy('subject_id')
        ->get(['subject_id', 'operation'])
        ->map(static fn (object $row): array => [
            'subject_id' => (string) $row->subject_id,
            'operation' => (string) $row->operation,
        ])
        ->all();
}

/**
 * @return array<int, string>
 */
function syncIdsForOperation(VectorIndexSyncOperation $operation): array
{
    return collect(vectorSyncRows())
        ->filter(static fn (array $row): bool => $row['operation'] === $operation->value)
        ->pluck('subject_id')
        ->sort()
        ->values()
        ->all();
}

/**
 * @param array<int, string> $ids
 * @return array<int, string>
 */
function sortedIds(array $ids): array
{
    return collect($ids)->sort()->values()->all();
}

it('enqueues only self and parent when creating a child term', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);

    markTermsAsSynced([$root->refresh()]);

    $child = createChildTerm($taxonomy, $root, [
        'name' => 'Child',
        'description' => 'Needle trees',
    ]);

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe([
        ...sortedIds([$root->id, $child->id]),
    ]);
});

it('deduplicates subtree recalculation when parent and current term are renamed before dispatch', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);
    $child = createChildTerm($taxonomy, $root, ['name' => 'Child']);
    $grandchild = createChildTerm($taxonomy, $child, ['name' => 'Grandchild']);

    markTermsAsSynced([
        $root->refresh(),
        $child->refresh(),
        $grandchild->refresh(),
    ]);

    $root->update(['name' => 'Root v2']);
    $child->update(['name' => 'Child v2']);

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe(
        sortedIds([$child->id, $grandchild->id, $root->id]),
    );
});

it('enqueues self descendants and both parents on move', function () {
    $taxonomy = createTaxonomy();
    $rootA = createRootTerm($taxonomy, ['name' => 'Root A']);
    $rootB = createRootTerm($taxonomy, ['name' => 'Root B']);
    $child = createChildTerm($taxonomy, $rootA, ['name' => 'Child']);
    $grandchild = createChildTerm($taxonomy, $child, ['name' => 'Grandchild']);

    markTermsAsSynced([
        $rootA->refresh(),
        $rootB->refresh(),
        $child->refresh(),
        $grandchild->refresh(),
    ]);

    $child->appendToNode($rootB)->save();
    $child->refresh();
    $grandchild->refresh();

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe(
        sortedIds([$child->id, $grandchild->id, $rootA->id, $rootB->id]),
    );
});

it('enqueues subtree deletes and only external parent upsert on subtree deletion', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);
    $child = createChildTerm($taxonomy, $root, ['name' => 'Child']);
    $grandchild = createChildTerm($taxonomy, $child, ['name' => 'Grandchild']);

    markTermsAsSynced([
        $root->refresh(),
        $child->refresh(),
        $grandchild->refresh(),
    ]);

    $child->delete();

    expect(syncIdsForOperation(VectorIndexSyncOperation::DELETE))->toBe([
        $child->id,
        $grandchild->id,
    ]);

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe([
        $root->id,
    ]);
});

it('scanner requeues only the changed term for direct description edits and does not touch parent', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);
    $child = createChildTerm($taxonomy, $root, ['name' => 'Child', 'description' => 'alpha']);

    markTermsAsSynced([
        $root->refresh(),
        $child->refresh(),
    ]);

    DB::table('taxonomy_terms')
        ->where('id', $child->id)
        ->update([
            'description' => 'beta',
            'updated_at' => now()->addSecond(),
        ]);

    app(ScanVectorIndexesAction::class)->execute([TaxonomyTermVectorIndex::KEY]);

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe([
        $child->id,
    ]);
});

it('scanner detects deleted terms without touching surviving parent', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);
    $child = createChildTerm($taxonomy, $root, ['name' => 'Child']);

    markTermsAsSynced([
        $root->refresh(),
        $child->refresh(),
    ]);

    TaxonomyTerm::withoutEvents(function () use ($child): void {
        $child->delete();
    });

    app(ScanVectorIndexesAction::class)->execute([TaxonomyTermVectorIndex::KEY]);

    expect(syncIdsForOperation(VectorIndexSyncOperation::DELETE))->toBe([
        $child->id,
    ]);

    expect(syncIdsForOperation(VectorIndexSyncOperation::UPSERT))->toBe([]);
});

it('processes deduplicated sync rows with a single embeddings batch and single qdrant upsert', function () {
    $taxonomy = createTaxonomy();
    $root = createRootTerm($taxonomy, ['name' => 'Root']);
    $child = createChildTerm($taxonomy, $root, ['name' => 'Child']);
    $grandchild = createChildTerm($taxonomy, $child, ['name' => 'Grandchild']);

    markTermsAsSynced([
        $root->refresh(),
        $child->refresh(),
        $grandchild->refresh(),
    ]);

    $root->update(['name' => 'Root v2']);
    $child->update(['name' => 'Child v2']);

    $embeddings = Mockery::mock(GenerateEmbeddingsAction::class);
    $embeddings->shouldReceive('execute')
        ->once()
        ->with(Mockery::on(static fn (array $texts): bool => count($texts) === 3))
        ->andReturn([
            [0.1, 0.2, 0.3],
            [0.4, 0.5, 0.6],
            [0.7, 0.8, 0.9],
        ]);
    $this->app->instance(GenerateEmbeddingsAction::class, $embeddings);

    $qdrant = Mockery::mock(Qdrant::class);
    $qdrant->shouldReceive('upsertPoints')
        ->once()
        ->with(
            config('taxonomy-vector-indexing.collections.terms', 'taxonomy_terms'),
            Mockery::on(static function (array $points) use ($root, $child, $grandchild): bool {
                $ids = collect($points)
                    ->map(static fn (QdrantUpsertPoint $point): string => $point->id)
                    ->sort()
                    ->values()
                    ->all();

                return $ids === collect([$root->id, $child->id, $grandchild->id])->sort()->values()->all();
            }),
        )
        ->andReturn(QdrantUpsertResponse::fromArray([
            'status' => 'ok',
            'time' => 0.01,
            'result' => [
                'status' => 'acknowledged',
                'operation_id' => 1,
            ],
        ]));
    $qdrant->shouldReceive('deletePoints')->never();
    $this->app->instance(Qdrant::class, $qdrant);

    $claim = app(ClaimVectorIndexSyncRowsAction::class)->execute(10);

    expect($claim['sync_ids'])->toHaveCount(3)
        ->and($claim['reservation_token'])->not->toBeNull();

    $processed = app(SyncVectorIndexChunkAction::class)->execute(
        $claim['reservation_token'],
        $claim['sync_ids'],
    );

    expect($processed)->toBe(3)
        ->and(DB::table('vector_index_syncs')->count())->toBe(0)
        ->and(DB::table('vector_index_states')->count())->toBe(3);
});
