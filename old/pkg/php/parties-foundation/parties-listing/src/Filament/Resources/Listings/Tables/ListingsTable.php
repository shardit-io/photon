<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Tables;

use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Listing\Enums\PartyListingStatus;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Support\PartyListingSubjectPresenter;
use Init\Taxonomy\Models\TaxonomyTerm;

class ListingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('party_name')
                    ->label('Участник')
                    ->state(fn(PartyListing $record): string => PartyListingSubjectPresenter::partyLabel($record->party))
                    ->sortable(),

                TextColumn::make('subject_type')
                    ->label('Subject')
                    ->state(fn(PartyListing $record): string => PartyListingSubjectPresenter::subjectTypeLabel($record->subject))
                    ->badge(),

                TextColumn::make('subject_label')
                    ->label('Объект')
                    ->state(fn(PartyListing $record): string => PartyListingSubjectPresenter::subjectLabel($record->subject))
                    ->description(fn(PartyListing $record): ?string => $record->slug)
                    ->url(fn(PartyListing $record): ?string => PartyListingSubjectPresenter::subjectUrl($record)),

                TextColumn::make('type')
                    ->label('Тип')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('display_name')
                    ->label('Название')
                    ->searchable(query: fn (Builder $query, string $search): Builder => static::applyTranslationSearch($query, $search))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByTranslation('display_name', $direction)),


                TextColumn::make('terms.name')
                    ->label('Категории')
                    ->badge()
                    ->color('info')
                    ->listWithLineBreaks()
                    ->limitList(3),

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
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(PartyListingStatus::options()),

                SelectFilter::make('subject_type')
                    ->label('Subject')
                    ->options([
                        \Init\Parties\Models\Party::class => 'Участник',
                        \Init\Parties\Models\PartyContact::class => 'Контакт',
                        \Init\Parties\Models\PartyAddress::class => 'Адрес',
                    ]),

                SelectFilter::make('categories_listings')
                    ->label('Категория')
                    ->multiple()
                    ->options(fn(): array => TaxonomyTerm::query()
                        ->withTranslation()
                        ->whereHas(
                            'taxonomy',
                            fn(Builder $query): Builder => $query->where('code', PartyListingTaxonomy::CATEGORIES->value)
                        )
                        ->orderByTranslation('name')
                        ->get()
                        ->mapWithKeys(static fn (TaxonomyTerm $term): array => [$term->id => $term->name])
                        ->all())
                    ->query(fn(Builder $query, array $data): Builder => $query->when(
                        filled($data['values'] ?? []),
                        fn(Builder $query): Builder => $query->whereHas(
                            'terms',
                            fn(Builder $termsQuery): Builder => $termsQuery->whereIn('taxonomy_terms.id', $data['values'])
                        )
                    ))
                    ->preload(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Открыть')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn(PartyListing $record): ?string => PartyListingSubjectPresenter::subjectUrl($record)),
            ]);
    }

    protected static function applyTranslationSearch(Builder $query, string $search): Builder
    {
        $like = '%' . $search . '%';

        return $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->whereTranslationLike('display_name', $like)
                ->orWhereTranslationLike('description', $like);
        });
    }
}
