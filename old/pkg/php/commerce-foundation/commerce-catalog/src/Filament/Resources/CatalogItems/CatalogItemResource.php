<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogItems;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Ext\CatalogItemFilamentExtRegistry;
use Init\Commerce\Catalog\Filament\Cluster\CommerceCluster;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages\CreateCatalogItem;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages\EditCatalogItem;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages\ListCatalogItems;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Pages\ProductRevisionHistory;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Schemas\CatalogItemForm;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\Tables\CatalogItemsTable;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Filament\Releases\PreviewModeToggle;
use Init\Photon\VersionedState\Command;

class CatalogItemResource extends EventSourcedResource
{
    protected static ?string $model = CatalogItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $cluster = CommerceCluster::class;

    protected static ?string $slug = 'catalog-items';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Каталог';

    protected static ?string $modelLabel = 'Позиция каталога';

    protected static ?string $pluralModelLabel = 'Каталог';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->liveProjection();
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return CatalogItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CatalogItemsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return CatalogItemFilamentExtRegistry::getRelationManagers();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCatalogItems::route('/'),
            'create' => CreateCatalogItem::route('/create'),
            'edit' => EditCatalogItem::route('/{record}/edit'),
            'history' => ProductRevisionHistory::route('/{record}/history'),
        ];
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new CreateProduct(
            aggregateId: $newId,
            payload: static::payloadFromData($data),
            expectedAggregateVersion: 0,
        );
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        $releaseId = $data['_photon_resolved_release_id'] ?? app(PreviewModeToggle::class)->activeFromRequest();
        $releaseId = is_string($releaseId) && $releaseId !== '' ? $releaseId : null;

        return new SaveProductDraft(
            aggregateId: (string) $record->getKey(),
            payload: static::payloadFromData($data),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $record->draft_aggregate_version ?? $record->current_aggregate_version ?? $record->version ?? 0),
            releaseId: $releaseId,
        );
    }

    public static function commandForDelete(Model $record): Command
    {
        throw new \LogicException('Catalog items are archived or unpublished through their event-sourced lifecycle, not deleted.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function payloadFromData(array $data): array
    {
        return ProductPayload::normalize([
            'type' => $data['type'] ?? null,
            'status' => $data['status'] ?? null,
            'sku' => $data['sku'] ?? null,
            'name' => $data['name'] ?? null,
            'slug' => $data['slug'] ?? null,
            'description' => $data['description'] ?? null,
            'base_price_amount' => $data['base_price_amount'] ?? 0,
            'currency' => $data['currency'] ?? null,
            'manual_price_amount' => $data['manual_price_amount'] ?? null,
            'effective_price_amount' => $data['effective_price_amount'] ?? 0,
            'pricing_source' => $data['pricing_source'] ?? null,
            'inventory_mode' => $data['inventory_mode'] ?? null,
            'service_duration_minutes' => $data['service_duration_minutes'] ?? null,
            'meta' => $data['meta'] ?? [],
        ]);
    }
}
