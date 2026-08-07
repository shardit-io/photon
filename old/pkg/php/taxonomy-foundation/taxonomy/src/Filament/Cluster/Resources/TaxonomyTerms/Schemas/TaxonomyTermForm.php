<?php

namespace Init\Taxonomy\Filament\Cluster\Resources\TaxonomyTerms\Schemas;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Filament\Schemas\Components\Utilities\Set;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;
use Init\Taxonomy\Support\TranslatableLocales;

class TaxonomyTermForm
{
    public static function configure(Schema $schema): Schema
    {
        $extensions = array_map(
            static fn (mixed $component): mixed => is_callable($component) ? $component() : $component,
            TaxonomyTermFilamentExtRegistry::getFormComponents(),
        );

        return $schema
            ->components([
                Section::make()
                    ->schema([

                        Select::make('taxonomy_id')
                            ->options(fn (): array => static::taxonomyOptions())
                            ->required()
                            ->searchable()
                            ->live()
                            ->preload()
                            ->label('Таксономия'),

                        SelectTree::make('parent_id')
                            ->query(function ($query, $get) {
                                $query = ($query ?? TaxonomyTerm::query())
                                    ->withTranslation();

                                if ($taxonomyId = $get('taxonomy_id')) {
                                    $query->where('taxonomy_id', $taxonomyId);
                                }

                                if ($id = $get('id')) {
                                    $query->where('id', '!=', $id);
                                }

                                return $query;
                            }, 'name', 'parent_id')
                            ->independent(false)
                            ->disabled(fn($get) => !$get('taxonomy_id'))
                            ->placeholder("Выберите термин")
                            ->enableBranchNode()
                            ->label('Родительский термин'),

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

                Section::make('Расширения')
                    ->visible(filled($extensions))
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                            'xl' => 4,
                        ])->schema($extensions),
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

    /**
     * @return array<string, string>
     */
    protected static function taxonomyOptions(): array
    {
        return Taxonomy::query()
            ->withTranslation()
            ->orderByTranslation('name')
            ->get()
            ->mapWithKeys(static fn (Taxonomy $taxonomy): array => [$taxonomy->id => $taxonomy->name])
            ->all();
    }
}
