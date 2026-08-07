<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Models\Party;

class PartyRelationshipsSection
{
    public static function make(): Section
    {
        return Section::make('Связи')
            ->schema([
                Repeater::make('outgoingRelationships')
                    ->relationship('outgoingRelationships')
                    ->label('Исходящие связи')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        Select::make('to_party_id')
                            ->label('Кому')
                            ->relationship(
                                'toParty',
                                'legal_name',
                                fn (Builder $query): Builder => $query->select([
                                    'parties.id',
                                    'parties.display_name',
                                    'parties.legal_name',
                                ])
                            )
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn (Party $record): string => $record->display_name ?: $record->legal_name)
                            ->required(),
                        Select::make('type')
                            ->label('Тип связи')
                            ->options([
                                'organization_employs_person' => 'Организация нанимает физ. лицо',
                                'organization_has_contact_person' => 'Контактное лицо организации',
                                'parent_of' => 'Материнская сторона',
                                'other' => 'Другое',
                            ])
                            ->required()
                            ->searchable(),
                        Select::make('status')
                            ->label('Статус')
                            ->options([
                                'active' => 'Активна',
                                'inactive' => 'Неактивна',
                                'pending' => 'Ожидает',
                                'archived' => 'Архив',
                            ])
                            ->required()
                            ->searchable(),
                        DateTimePicker::make('started_at')
                            ->label('Начало'),
                        DateTimePicker::make('ended_at')
                            ->label('Завершение'),
                        KeyValue::make('meta')
                            ->label('Meta')
                            ->columnSpanFull(),
                    ]),
                Repeater::make('incomingRelationships')
                    ->relationship('incomingRelationships')
                    ->label('Входящие связи')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        Select::make('from_party_id')
                            ->label('От кого')
                            ->relationship(
                                'fromParty',
                                'legal_name',
                                fn (Builder $query): Builder => $query->select([
                                    'parties.id',
                                    'parties.display_name',
                                    'parties.legal_name',
                                ])
                            )
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn (Party $record): string => $record->display_name ?: $record->legal_name)
                            ->required(),
                        Select::make('type')
                            ->label('Тип связи')
                            ->options([
                                'organization_employs_person' => 'Организация нанимает физ. лицо',
                                'organization_has_contact_person' => 'Контактное лицо организации',
                                'parent_of' => 'Материнская сторона',
                                'other' => 'Другое',
                            ])
                            ->required()
                            ->searchable(),
                        Select::make('status')
                            ->label('Статус')
                            ->options([
                                'active' => 'Активна',
                                'inactive' => 'Неактивна',
                                'pending' => 'Ожидает',
                                'archived' => 'Архив',
                            ])
                            ->required()
                            ->searchable(),
                        DateTimePicker::make('started_at')
                            ->label('Начало'),
                        DateTimePicker::make('ended_at')
                            ->label('Завершение'),
                        KeyValue::make('meta')
                            ->label('Meta')
                            ->columnSpanFull(),
                    ]),
            ])
            ->collapsible();
    }
}
