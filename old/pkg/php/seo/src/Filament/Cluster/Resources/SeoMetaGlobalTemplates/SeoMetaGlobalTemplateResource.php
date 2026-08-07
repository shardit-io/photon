<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Pages\CreateSeoMetaGlobalTemplate;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Pages\EditSeoMetaGlobalTemplate;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Pages\ListSeoMetaGlobalTemplates;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Schemas\SeoMetaGlobalTemplateForm;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Tables\SeoMetaGlobalTemplatesTable;
use Init\Seo\Filament\Cluster\SeoCluster;
use Init\Seo\Models\SeoMetaGlobalTemplate;

class SeoMetaGlobalTemplateResource extends Resource
{
    protected static ?string $model = SeoMetaGlobalTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $cluster = SeoCluster::class;

    protected static ?string $slug = 'global-templates';

    protected static ?string $navigationLabel = 'Глобальные шаблоны';

    protected static ?string $modelLabel = 'глобальный шаблон';

    protected static ?string $pluralModelLabel = 'Глобальные шаблоны';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return SeoMetaGlobalTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SeoMetaGlobalTemplatesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeoMetaGlobalTemplates::route('/'),
            'create' => CreateSeoMetaGlobalTemplate::route('/create'),
            'edit' => EditSeoMetaGlobalTemplate::route('/{record}/edit'),
        ];
    }
}
