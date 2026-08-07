<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleasePublisher;

it('stages release previews for catalog items and publishes them back to live state', function (): void {
    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'RELEASE-ITEM-001',
        'name' => 'Release Live Product',
        'slug' => 'release-live-product',
    ]));

    publishCatalogProduct($productId, 1);

    $releaseId = (string) Str::uuid7();
    app(EventStore::class)->append(
        Release::create('Catalog release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    saveCatalogProductDraft(
        $productId,
        catalogProductPayload([
            'sku' => 'RELEASE-ITEM-001',
            'name' => 'Release Preview Product',
            'slug' => 'release-preview-product',
            'manual_price_amount' => 2400,
        ]),
        expectedVersion: 0,
        releaseId: $releaseId,
    );

    $preview = CatalogItem::query()
        ->withReleasePlaceholders()
        ->findOrFail($productId);

    expect($preview->release_payload['release_id'] ?? null)->toBe($releaseId)
        ->and($preview->release_payload['payload']['slug'] ?? null)->toBe('release-preview-product')
        ->and(DB::table('release_contents')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', 'catalog_item')
            ->where('aggregate_id', $productId)
            ->value('summary'))->not->toBeNull();

    $manifest = withCatalogReleaseAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
    );

    $published = CatalogItem::query()->findOrFail($productId);

    expect($manifest->entries())->toHaveCount(1)
        ->and($manifest->entries()[0]->aggregateId)->toBe($productId)
        ->and($published->current_payload['name'] ?? null)->toBe('Release Preview Product')
        ->and($published->current_payload['slug'] ?? null)->toBe('release-preview-product')
        ->and($published->effective_price_amount)->toBe(2400)
        ->and($published->release_payload)->toBeNull()
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->count())->toBe(0);
});
