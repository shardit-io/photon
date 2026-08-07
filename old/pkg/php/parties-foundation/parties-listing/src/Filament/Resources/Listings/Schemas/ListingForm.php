<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Schemas;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Init\Parties\Listing\Enums\PartyListingStatus;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Parties\Listing\Ext\PartyListingFilamentExtRegistry;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Support\TranslatableLocales;
use Init\Taxonomy\Models\TaxonomyTerm;

class ListingForm
{
    public static function configure(Schema $schema): Schema
    {
        $extensions = array_map(
            static fn (mixed $component): mixed => is_callable($component) ? $component() : $component,
            PartyListingFilamentExtRegistry::getFormComponents(),
        );

        $tabs = [
            Tabs\Tab::make('Основная информация')
                ->schema([static::detailsSection()]),

            Tabs\Tab::make('Медиа')
                ->schema([static::mediaSection()]),
        ];

        if (filled($extensions)) {
            $tabs[] = Tabs\Tab::make('Расширения')
                ->schema([
                    Grid::make([
                        'default' => 1,
                        'md' => 2,
                        'xl' => 4,
                    ])
                        ->schema($extensions),
                ]);
        }

        return $schema
            ->components([
                Tabs::make('Tabs')
                    ->tabs($tabs)
                    ->columnSpanFull(),
            ]);
    }

    public static function relationshipGroup(array $schema): Group
    {
        return Group::make()
            ->relationship('listing')
            ->schema($schema);
    }

    public static function detailsSection(): Section
    {
        return Section::make('Объявление')
            ->schema([
                TextInput::make('slug')
                    ->label('Ярлык (Slug)')
                    ->unique(ignoreRecord: true)
                    ->columnSpan(1),

                // TODO: add options registry (registry class, option class with color, label, value)
                TextInput::make('type')
                    ->label('Тип')
                    ->columnSpan(1),

                Select::make('status')
                    ->label('Статус')
                    ->options(PartyListingStatus::options())
                    ->default(PartyListingStatus::DRAFT->value)
                    ->required()
                    ->native(false)
                    ->columnSpan(1),

                SelectTree::make('terms')
                    ->relationship('terms', 'name', 'parent_id', function ($query) {
                        return $query
                            ->withTranslation()
                            ->whereHas('taxonomy', fn($q) => $q->where('code', PartyListingTaxonomy::CATEGORIES->value));
                    })
                    ->independent(false)
                    ->placeholder('Выберите категорию')
                    ->label('Категория'),

                Section::make('Переводы')
                    ->schema([
                        Tabs::make('translations')
                            ->tabs(static::translationTabs())
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ])
            ->columns(3)
            ->columnSpanFull();
    }

    public static function mediaSection(): Section
    {
        return Section::make('Медиа')
            ->schema([
                static::mediaUpload(),
            ]);
    }

    public static function mediaUpload(): Component
    {
        return SpatieMediaLibraryFileUpload::make('images')
            ->label('Фотографии')
            ->collection('images')
            ->multiple()
            ->reorderable()
            ->image();
    }

    /**
     * @return array<int, Tabs\Tab>
     */
    public static function translationTabs(): array
    {
        return array_map(
            fn (string $locale): Tabs\Tab => Tabs\Tab::make(Str::upper($locale))
                ->schema([
                    TextInput::make($locale . '.display_name')
                        ->label('Название')
                        ->required($locale === TranslatableLocales::primary())
                        ->live(onBlur: true)
                        ->afterStateUpdated(
                            fn (string $operation, ?string $state, $set) => $operation === 'create' && $locale === TranslatableLocales::primary()
                                ? $set('slug', Str::slug((string) $state))
                                : null,
                        )
                        ->columnSpanFull(),
                    Textarea::make($locale . '.description')
                        ->label('Описание')
                        ->rows(5)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            TranslatableLocales::editable(),
        );
    }

    /**
     * @return array<string, array{display_name:?string,description:?string}>
     */
    public static function translationState(?PartyListing $listing): array
    {
        $state = [];

        foreach (TranslatableLocales::editable() as $locale) {
            $translation = $listing?->translate($locale);

            $state[$locale] = [
                'display_name' => $translation?->display_name,
                'description' => $translation?->description,
            ];
        }

        return $state;
    }
}
