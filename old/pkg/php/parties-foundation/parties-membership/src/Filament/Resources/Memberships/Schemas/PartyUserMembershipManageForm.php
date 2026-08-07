<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;
use Init\Parties\Membership\Support\PartyMembershipPresenter;
use Init\Parties\Membership\Support\PartyMembershipUserConfig;

class PartyUserMembershipManageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Пользователи')
                    ->schema([
                        Repeater::make('userMemberships')
                            ->relationship('userMemberships')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Добавить пользователя')
                            ->columns(2)
                            ->collapsible()
                            ->schema([
                                Select::make('user_id')
                                    ->label('Пользователь')
                                    ->relationship(
                                        name: 'user',
                                        titleAttribute: PartyMembershipUserConfig::labelAttribute(),
                                        modifyQueryUsing: fn(Builder $query): Builder => $query,
                                    )
                                    ->preload()
                                    ->searchable()
                                    ->getOptionLabelFromRecordUsing(fn(Model $record): string => PartyMembershipPresenter::userLabel($record))
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->required(),

                                Select::make('role')
                                    ->label('Роль')
                                    ->options(PartyUserMembershipRole::options())
                                    ->default(PartyUserMembershipRole::MEMBER->value)
                                    ->required()
                                    ->searchable()
                                    ->selectablePlaceholder(false),

                                Select::make('status')
                                    ->label('Статус')
                                    ->options(PartyUserMembershipStatus::options())
                                    ->default(PartyUserMembershipStatus::ACTIVE->value)
                                    ->required()
                                    ->searchable()
                                    ->selectablePlaceholder(false),

                                KeyValue::make('meta')
                                    ->label('Meta')
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }
}
