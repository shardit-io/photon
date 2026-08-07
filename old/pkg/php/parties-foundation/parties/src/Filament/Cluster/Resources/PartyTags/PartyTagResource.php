<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Init\Parties\Filament\Cluster\Resources\PartyTags\Pages\CreatePartyTag;
use Init\Parties\Filament\Cluster\Resources\PartyTags\Pages\EditPartyTag;
use Init\Parties\Filament\Cluster\Resources\PartyTags\Pages\ListPartyTags;
use Init\Parties\Filament\Cluster\Resources\PartyTags\Schemas\PartyTagForm;
use Init\Parties\Filament\Cluster\Resources\PartyTags\Tables\PartyTagsTable;
use Init\Parties\Filament\Cluster\PartiesCluster;
use Init\Parties\Models\PartyTag;

class PartyTagResource extends Resource
{
    protected static ?string $model = PartyTag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $cluster = PartiesCluster::class;

    protected static ?string $slug = 'party-tags';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Теги';

    protected static ?string $modelLabel = 'Тег';

    protected static ?string $pluralModelLabel = 'Теги';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static function form(Schema $schema): Schema
    {
        return PartyTagForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartyTagsTable::configure($table);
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
            'index' => ListPartyTags::route('/'),
            'create' => CreatePartyTag::route('/create'),
            'edit' => EditPartyTag::route('/{record}/edit'),
        ];
    }
}
