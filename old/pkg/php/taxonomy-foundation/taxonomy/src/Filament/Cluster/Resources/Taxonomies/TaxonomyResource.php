<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Filament\Cluster\TaxonomiesCluster;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages\CreateTaxonomy;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages\EditTaxonomy;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Pages\ListTaxonomies;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Schemas\TaxonomyForm;
use Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Tables\TaxonomiesTable;

class TaxonomyResource extends Resource
{
    protected static ?string $model = \Init\Taxonomy\Models\Taxonomy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;
    protected static ?string $cluster = \Init\Taxonomy\Filament\Cluster\TaxonomiesCluster::class;

    protected static ?string $slug = 'taxonomies';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Таксономии';

    protected static ?string $modelLabel = 'Таксономи';

    protected static ?string $pluralModelLabel = 'Таксономии';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTranslation();
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return TaxonomyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TaxonomiesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxonomies::route('/'),
            'create' => CreateTaxonomy::route('/create'),
            'edit' => EditTaxonomy::route('/{record}/edit'),
        ];
    }
}
