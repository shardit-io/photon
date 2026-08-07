<?php

namespace Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Commerce\Catalog\Filament\Cluster\CommerceCluster;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Pages\CreateCatalogPriceRule;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Pages\EditCatalogPriceRule;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Pages\ListCatalogPriceRules;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Schemas\CatalogPriceRuleForm;
use Init\Commerce\Catalog\Filament\Resources\CatalogPriceRules\Tables\CatalogPriceRulesTable;
use Init\Commerce\Catalog\Models\CatalogPriceRule;

class CatalogPriceRuleResource extends Resource
{
    protected static ?string $model = CatalogPriceRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?string $cluster = CommerceCluster::class;

    protected static ?string $slug = 'catalog-price-rules';

    protected static ?string $navigationLabel = 'Markup Rules';

    protected static ?string $modelLabel = 'Markup rule';

    protected static ?string $pluralModelLabel = 'Markup rules';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return CatalogPriceRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CatalogPriceRulesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCatalogPriceRules::route('/'),
            'create' => CreateCatalogPriceRule::route('/create'),
            'edit' => EditCatalogPriceRule::route('/{record}/edit'),
        ];
    }
}
