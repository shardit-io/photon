<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Pages\CreateSeoMetaResourceTemplate;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Pages\EditSeoMetaResourceTemplate;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Pages\ListSeoMetaResourceTemplates;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Schemas\SeoMetaResourceTemplateForm;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Tables\SeoMetaResourceTemplatesTable;
use Init\Seo\Filament\Cluster\SeoCluster;
use Init\Seo\Models\SeoMetaResourceTemplate;

class SeoMetaResourceTemplateResource extends Resource
{
    protected static ?string $model = SeoMetaResourceTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $cluster = SeoCluster::class;

    protected static ?string $slug = 'resource-templates';

    protected static ?string $navigationLabel = 'Шаблоны ресурсов';

    protected static ?string $modelLabel = 'шаблон ресурса';

    protected static ?string $pluralModelLabel = 'Шаблоны ресурсов';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return SeoMetaResourceTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SeoMetaResourceTemplatesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeoMetaResourceTemplates::route('/'),
            'create' => CreateSeoMetaResourceTemplate::route('/create'),
            'edit' => EditSeoMetaResourceTemplate::route('/{record}/edit'),
        ];
    }
}
