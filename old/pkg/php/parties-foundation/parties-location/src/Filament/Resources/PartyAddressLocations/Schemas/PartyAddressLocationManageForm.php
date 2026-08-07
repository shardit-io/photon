<?php

namespace Init\Parties\Location\Filament\Resources\PartyAddressLocations\Schemas;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Init\Locations\Models\Location;
use Init\Parties\Location\Support\PartyAddressLocationPresenter;

class PartyAddressLocationManageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Привязка')
                    ->description('Локацию можно выбрать вручную или переопределить по сохраненным координатам адреса.')
                    ->schema([
                        Select::make('loc_id')
                            ->label('Локация')
                            ->relationship(
                                name: 'location',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn(Builder $query): Builder => $query
                                    ->searchable()
                                    ->with('country')
                                    ->orderBy('name'),
                            )
                            ->searchable()
                            ->getOptionLabelFromRecordUsing(
                                fn(Location $record): string => PartyAddressLocationPresenter::locationOptionLabel($record),
                            )
                            ->placeholder('Локация не выбрана')
                            ->helperText('Изменение сохранится только после нажатия кнопки "Сохранить локацию".')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
