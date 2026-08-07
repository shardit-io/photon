<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Publication\Filament\Cluster\PublicationsCluster;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\Pages\CreatePublicationCategory;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\Pages\EditPublicationCategory;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\Pages\ListPublicationCategories;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\Schemas\PublicationCategoryForm;
use Init\Publication\Filament\Cluster\Resources\PublicationCategories\Tables\PublicationCategoriesTable;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Models\TaxonomyTerm;
use UnitEnum;

class PublicationCategoryResource extends Resource
{
    protected static ?string $model = TaxonomyTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $cluster = PublicationsCluster::class;

    protected static ?string $slug = 'publication-categories';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Категории публикаций';

    protected static string|UnitEnum|null $navigationGroup = 'Дополнительно';

    protected static ?int $navigationSort = 110;

    protected static ?string $modelLabel = 'Категория публикации';

    protected static ?string $pluralModelLabel = 'Категории публикаций';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['taxonomy', 'parent', 'ancestors'])
            ->whereHas('taxonomy', fn (Builder $query): Builder => $query->whereIn('code', PublicationEntityRegistry::categoryTaxonomyCodes()));

        if ($entityCode = static::getScopedEntityCode()) {
            $query->whereHas('taxonomy', fn (Builder $builder): Builder => $builder->where('code', PublicationEntityRegistry::entity($entityCode)['category_taxonomy_code']));
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }

    public static function form(Schema $schema): Schema
    {
        return PublicationCategoryForm::configure($schema, lockedEntityCode: static::getScopedEntityCode());
    }

    public static function table(Table $table): Table
    {
        return PublicationCategoriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return TaxonomyTermFilamentExtRegistry::getRelationManagers();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublicationCategories::route('/'),
            'create' => CreatePublicationCategory::route('/create'),
            'edit' => EditPublicationCategory::route('/{record}/edit'),
        ];
    }

    public static function getScopedEntityCode(): ?string
    {
        return null;
    }
}
