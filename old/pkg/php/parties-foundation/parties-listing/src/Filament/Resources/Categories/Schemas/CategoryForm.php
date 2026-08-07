<?php

namespace Init\Parties\Listing\Filament\Resources\Categories\Schemas;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Filament\Schemas\Components\Utilities\Set;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Parties\Listing\Support\TranslatableLocales;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        $taxonomy = Taxonomy::where('code', 'categories_listings')->first();
        if (!$taxonomy) {
            throw new \Exception('Taxonomy not found');
        }

        return $schema
            ->components([
                Section::make()
                    ->schema([
                        SelectTree::make('parent_id')
                            ->query(function ($query, $get) {
                                $query = ($query ?? TaxonomyTerm::query())
                                    ->withTranslation();

                                $query->whereHas('taxonomy', fn($q) => $q->where('code', PartyListingTaxonomy::CATEGORIES->value));

                                if ($id = $get('id')) {
                                    $query->where('id', '!=', $id);
                                }

                                return $query;
                            }, 'name', 'parent_id')
                            ->independent(false)
                            ->placeholder("Выберите термин")
                            ->enableBranchNode()
                            ->label('Родительский термин')
                            ->columnSpanFull(),

                        TextInput::make('slug')
                            ->label('Слаг')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('Порядок')
                            ->numeric()
                            ->default(0),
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
                        ->live(onBlur: true)
                        ->afterStateUpdated(
                            fn (string $operation, ?string $state, Set $set) => $operation === 'create' && $locale === TranslatableLocales::primary()
                                ? $set('slug', Str::slug((string) $state))
                                : null,
                        )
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
    public static function translationState(?TaxonomyTerm $term): array
    {
        $state = [];

        foreach (TranslatableLocales::editable() as $locale) {
            $translation = $term?->translate($locale);

            $state[$locale] = [
                'name' => $translation?->name,
                'description' => $translation?->description,
            ];
        }

        return $state;
    }
}
