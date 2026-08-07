<?php

namespace Init\Parties\Membership\Filament\Resources\Memberships\Tables;

use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Init\Parties\Membership\Enums\PartyUserMembershipRole;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;
use Init\Parties\Membership\Filament\Resources\Memberships\PartyUserMembershipResource;
use Init\Parties\Membership\Models\PartyUserMembership;
use Init\Parties\Membership\Support\PartyMembershipPresenter;

class PartyUserMembershipsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('party_label')
                    ->label('Участник')
                    ->state(fn (PartyUserMembership $record): string => PartyMembershipPresenter::partyLabel($record->party))
                    ->description(fn (PartyUserMembership $record): string => (string) $record->party_id),

                TextColumn::make('user_label')
                    ->label('Пользователь')
                    ->state(fn (PartyUserMembership $record): string => PartyMembershipPresenter::userLabel($record->user))
                    ->description(fn (PartyUserMembership $record): string => (string) $record->user_id),

                TextColumn::make('role')
                    ->label('Роль')
                    ->badge()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Создано')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Роль')
                    ->options(PartyUserMembershipRole::options()),

                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(PartyUserMembershipStatus::options()),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Открыть')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn (PartyUserMembership $record): ?string => $record->party
                        ? PartyUserMembershipResource::getUrl('party', ['party' => $record->party])
                        : null),
            ]);
    }
}
