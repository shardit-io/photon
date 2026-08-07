<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Seo\Filament\Cluster\Resources\SeoPages\Pages\CreateSeoPage;
use Init\Seo\Filament\Cluster\Resources\SeoPages\Pages\EditSeoPage;
use Init\Seo\Filament\Cluster\Resources\SeoPages\Pages\ListSeoPages;
use Init\Seo\Filament\Cluster\Resources\SeoPages\Schemas\SeoPageForm;
use Init\Seo\Filament\Cluster\Resources\SeoPages\Tables\SeoPagesTable;
use Init\Seo\Filament\Cluster\SeoCluster;
use Init\Seo\Models\SeoPage;

class SeoPageResource extends Resource
{
    protected static ?string $model = SeoPage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $cluster = SeoCluster::class;

    protected static ?string $slug = 'pages';

    protected static ?string $navigationLabel = 'SEO страницы';

    protected static ?string $modelLabel = 'SEO страница';

    protected static ?string $pluralModelLabel = 'SEO страницы';

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return SeoPageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SeoPagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeoPages::route('/'),
            'create' => CreateSeoPage::route('/create'),
            'edit' => EditSeoPage::route('/{record}/edit'),
        ];
    }
}
