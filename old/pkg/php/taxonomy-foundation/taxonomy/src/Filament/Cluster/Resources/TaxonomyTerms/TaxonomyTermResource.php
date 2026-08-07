<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Filament\Cluster\TaxonomiesCluster;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages\CreateTaxonomyTerm;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages\EditTaxonomyTerm;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Pages\ListTaxonomyTerms;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Schemas\TaxonomyTermForm;
use Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Tables\TaxonomyTermsTable;
use Init\Taxonomy\Models\TaxonomyTerm;

class TaxonomyTermResource extends Resource
{
    protected static ?string $model = \Init\Taxonomy\Models\TaxonomyTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;
    protected static ?string $cluster = TaxonomiesCluster::class;

    protected static ?string $slug = 'taxonomy-terms';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Термины';

    protected static ?string $modelLabel = 'термин';

    protected static ?string $pluralModelLabel = 'Термины';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTranslation()
            ->with([
                'taxonomy',
                'parent' => static fn (Builder $query): Builder => $query->withTranslation(),
                'ancestors' => static fn (Builder $query): Builder => $query
                    ->withTranslation()
                    ->defaultOrder(),
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return TaxonomyTermForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TaxonomyTermsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return TaxonomyTermFilamentExtRegistry::getRelationManagers();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxonomyTerms::route('/'),
            'create' => CreateTaxonomyTerm::route('/create'),
            'edit' => EditTaxonomyTerm::route('/{record}/edit'),
        ];
    }
}
