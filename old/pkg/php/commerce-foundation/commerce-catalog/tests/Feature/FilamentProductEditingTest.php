<?php

declare(strict_types=1);

use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages\EditCatalogItem;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Filament\ProductResource;
use Init\Photon\Filament\Releases\PreviewModeToggle;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;

final class TestEditCatalogItemPage extends EditCatalogItem
{
    public ?ConcurrencyException $capturedConflict = null;

    /** @var array<string, mixed> */
    public array $capturedConflictData = [];

    public function prime(CatalogItem $record): void
    {
        $this->record = $record;
        $this->afterFill();
    }

    public function resolveRecordForTest(int|string $key): Model
    {
        return $this->resolveRecord($key);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveDraftForTest(CatalogItem $record, array $data): Model
    {
        return $this->handleRecordUpdate($record, $data);
    }

    /**
     * @return list<string>
     */
    public function headerActionNamesForTest(): array
    {
        return array_map(
            static fn ($action): string => $action->getName(),
            $this->getHeaderActions(),
        );
    }

    public function expectedVersionForTest(): ?int
    {
        return $this->currentExpectedAggregateVersion();
    }

    protected function onEventSourcedConflict(Model $record, array $submittedData, ConcurrencyException $exception): void
    {
        $this->capturedConflict = $exception;
        $this->capturedConflictData = $submittedData;
    }
}

it('exposes the compat ProductResource alias for the event-sourced catalog resource', function (): void {
    expect(class_exists(ProductResource::class))->toBeTrue()
        ->and(is_a(ProductResource::class, CatalogItemResource::class, true))->toBeTrue();
});

it('preserves legacy price snapshots during import even when current pricing rules disagree', function (): void {
    DB::table('commerce_catalog_price_rules')->insert([
        'id' => (string) Str::uuid7(),
        'name' => 'Drifted rule',
        'is_active' => true,
        'priority' => 100,
        'item_type' => 'product',
        'currency' => 'KZT',
        'min_base_price_amount' => 1000,
        'max_base_price_amount' => 1000,
        'markup_type' => 'fixed',
        'markup_value' => 500,
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('commerce_catalog_items')->insert([
        'id' => '00000000-0000-0000-0000-000000000211',
        'type' => 'product',
        'status' => 'active',
        'sku' => 'LEGACY-PRICE-001',
        'name' => 'Legacy Price Snapshot',
        'slug' => 'legacy-price-snapshot',
        'description' => 'Imported from mutable storage',
        'base_price_amount' => 1000,
        'currency' => 'KZT',
        'manual_price_amount' => null,
        'effective_price_amount' => 1300,
        'pricing_source' => 'rule',
        'inventory_mode' => 'tracked',
        'service_duration_minutes' => null,
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('products:import-legacy')->assertExitCode(0);

    $record = CatalogItem::query()->findOrFail('00000000-0000-0000-0000-000000000211');

    expect($record->effective_price_amount)->toBe(1300)
        ->and($record->pricing_source->value)->toBe('rule')
        ->and($record->current_payload['effective_price_amount'] ?? null)->toBe(1300);
});

it('keeps the original expected aggregate version on the edit page after a concurrent draft write', function (): void {
    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'EDIT-PIN-001',
        'name' => 'Edit Pinning Item',
        'slug' => 'edit-pinning-item',
    ]));

    publishCatalogProduct($productId, 1);

    $record = CatalogItem::query()->findOrFail($productId);
    $page = new TestEditCatalogItemPage;
    $page->prime($record);

    expect($page->expectedVersionForTest())->toBe(4);

    saveCatalogProductDraft(
        $productId,
        catalogProductPayload([
            'sku' => 'EDIT-PIN-001',
            'name' => 'Concurrent Draft',
            'slug' => 'edit-pinning-item',
        ]),
        expectedVersion: 4,
    );

    expect(fn () => withCatalogMutationAccess(fn () => $page->saveDraftForTest($record, catalogProductPayload([
        'sku' => 'EDIT-PIN-001',
        'name' => 'User Draft',
        'slug' => 'edit-pinning-item',
    ]))))->toThrow(Halt::class);

    expect($page->capturedConflict)->toBeInstanceOf(ConcurrencyException::class)
        ->and($page->capturedConflictData['expected_aggregate_version'] ?? null)->toBe(4)
        ->and($page->expectedVersionForTest())->toBe(4);
});

it('resolves release preview edits from the authorized request context and hides live publish actions there', function (): void {
    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'PREVIEW-ITEM-001',
        'name' => 'Preview Item',
        'slug' => 'preview-item',
    ]));

    publishCatalogProduct($productId, 1);

    $releaseId = (string) Str::uuid7();
    app(EventStore::class)->append(
        Release::create('Preview release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    saveCatalogProductDraft(
        $productId,
        catalogProductPayload([
            'sku' => 'PREVIEW-ITEM-001',
            'name' => 'Preview Draft',
            'slug' => 'preview-draft',
        ]),
        expectedVersion: 0,
        releaseId: $releaseId,
    );

    app()->instance('request', Request::create('/admin/catalog-items/'.$productId.'/edit', 'GET', [
        PreviewModeToggle::QUERY_KEY => $releaseId,
    ]));

    $page = new TestEditCatalogItemPage;
    $record = withCatalogAndReleaseAccess(fn (): Model => $page->resolveRecordForTest($productId));
    $page->prime($record);

    expect($record)->toBeInstanceOf(CatalogItem::class)
        ->and($record->release_payload['release_id'] ?? null)->toBe($releaseId)
        ->and($page->headerActionNamesForTest())->toBe([]);
});

it('denies release draft saves when the caller lacks release permission', function (): void {
    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'RELEASE-GUARD-001',
        'name' => 'Release Guard Item',
        'slug' => 'release-guard-item',
    ]));

    publishCatalogProduct($productId, 1);

    $releaseId = (string) Str::uuid7();
    app(EventStore::class)->append(
        Release::create('Guarded release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    expect(fn () => withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new SaveProductDraft(
        aggregateId: $productId,
        payload: catalogProductPayload([
            'sku' => 'RELEASE-GUARD-001',
            'name' => 'Unauthorized Release Draft',
            'slug' => 'release-guard-item',
        ]),
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ))))->toThrow(AuthorizationException::class, 'You are not allowed to manage releases.');
});
