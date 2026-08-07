<?php

namespace Init\Parties\Listing\Filament\Resources\Categories;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Filament\Cluster\PartiesCluster;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Parties\Listing\Filament\Resources\Categories\Pages\CreateCategory;
use Init\Parties\Listing\Filament\Resources\Categories\Pages\EditCategory;
use Init\Parties\Listing\Filament\Resources\Categories\Pages\ListCategories;
use Init\Parties\Listing\Filament\Resources\Categories\Schemas\CategoryForm;
use Init\Parties\Listing\Filament\Resources\Categories\Tables\CategoriesTable;
use Init\Taxonomy\Models\TaxonomyTerm;

class CategoryResource extends Resource
{
    protected static ?string $model = TaxonomyTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $cluster = PartiesCluster::class;

    protected static ?string $slug = 'listing-categories';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Категории';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Категория';

    protected static ?string $pluralModelLabel = 'Категории';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withTranslation()
            ->with([
                'parent' => static fn (Builder $query): Builder => $query->withTranslation(),
                'ancestors' => static fn (Builder $query): Builder => $query
                    ->withTranslation()
                    ->defaultOrder(),
            ])
            ->whereHas('taxonomy', fn(Builder $query) => $query->where('code', PartyListingTaxonomy::CATEGORIES->value));
    }

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return CategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CategoriesTable::configure($table);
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
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
