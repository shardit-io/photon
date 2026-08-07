<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\Taxonomies\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Support\TranslatableLocales;

class TaxonomyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        TextInput::make('code')
                            ->label('Код')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Переводы')
                    ->schema([
                        Tabs::make('translations')
                            ->tabs(static::translationTabs())
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return array<int, Tabs\Tab>
     */
    public static function translationTabs(): array
    {
        return array_map(
            fn (string $locale): Tabs\Tab => Tabs\Tab::make(Str::upper($locale))
                ->schema([
                    TextInput::make($locale . '.name')
                        ->label('Название')
                        ->required($locale === TranslatableLocales::primary())
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Textarea::make($locale . '.description')
                        ->label('Описание')
                        ->maxLength(65535)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            TranslatableLocales::editable(),
        );
    }

    /**
     * @return array<string, array{name:?string,description:?string}>
     */
    public static function translationState(?Taxonomy $taxonomy): array
    {
        $state = [];

        foreach (TranslatableLocales::editable() as $locale) {
            $translation = $taxonomy?->translate($locale);

            $state[$locale] = [
                'name' => $translation?->name,
                'description' => $translation?->description,
            ];
        }

        return $state;
    }
}
