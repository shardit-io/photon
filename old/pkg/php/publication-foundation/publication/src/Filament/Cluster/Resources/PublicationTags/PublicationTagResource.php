<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationTags;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Publication\Filament\Cluster\PublicationsCluster;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages\CreatePublicationTag;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages\EditPublicationTag;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\Pages\ListPublicationTags;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\Schemas\PublicationTagForm;
use Init\Publication\Filament\Cluster\Resources\PublicationTags\Tables\PublicationTagsTable;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Models\TaxonomyTerm;
use UnitEnum;

class PublicationTagResource extends Resource
{
    protected static ?string $model = TaxonomyTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $cluster = PublicationsCluster::class;

    protected static ?string $slug = 'publication-tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Теги публикаций';

    protected static string|UnitEnum|null $navigationGroup = 'Дополнительно';

    protected static ?int $navigationSort = 120;

    protected static ?string $modelLabel = 'Тег публикации';

    protected static ?string $pluralModelLabel = 'Теги публикаций';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['taxonomy'])
            ->whereHas('taxonomy', fn (Builder $query): Builder => $query->whereIn('code', PublicationEntityRegistry::tagTaxonomyCodes()));

        if ($entityCode = static::getScopedEntityCode()) {
            $query->whereHas('taxonomy', fn (Builder $builder): Builder => $builder->where('code', PublicationEntityRegistry::entity($entityCode)['tag_taxonomy_code']));
        }

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }

    public static function form(Schema $schema): Schema
    {
        return PublicationTagForm::configure($schema, lockedEntityCode: static::getScopedEntityCode());
    }

    public static function table(Table $table): Table
    {
        return PublicationTagsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return TaxonomyTermFilamentExtRegistry::getRelationManagers();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublicationTags::route('/'),
            'create' => CreatePublicationTag::route('/create'),
            'edit' => EditPublicationTag::route('/{record}/edit'),
        ];
    }

    public static function getScopedEntityCode(): ?string
    {
        return null;
    }
}
