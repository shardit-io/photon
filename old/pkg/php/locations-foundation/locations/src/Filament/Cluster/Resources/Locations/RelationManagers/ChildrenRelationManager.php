<?php

namespace Init\Locations\Filament\Cluster\Resources\Locations\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Init\Locations\Filament\Cluster\Resources\Locations\Schemas\LocationForm;
use Init\Locations\Filament\Cluster\Resources\Locations\Tables\LocationsTable;

class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $title = 'Дочерние локации';

    protected static ?string $modelLabel = 'Дочерняя локация';

    protected static ?string $pluralModelLabel = 'Дочерние локации';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->children()->count();
    }

    public function form(Schema $schema): Schema
    {
        return LocationForm::configure($schema);
    }

    public function table(Table $table): Table
    {
        return LocationsTable::configure($table)
            ->recordTitleAttribute('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->headerActions([
                CreateAction::make(),
            ]);
    }
}
