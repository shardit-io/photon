<?php

namespace Init\Publication\Filament\Cluster\Resources\Publications\Schemas;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Init\Publication\Ext\PublicationFilamentExtRegistry;
use Init\Publication\Filament\Support\PublicationFilamentAccess;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationPayload;
use Init\Publication\Support\TranslatableLocales;
use Init\Taxonomy\Models\TaxonomyTerm;

class PublicationForm
{
    public static function configure(Schema $schema, ?string $lockedEntityCode = null, mixed $mode = null): Schema
    {
        $extensions = array_map(
            static fn (mixed $component): mixed => is_callable($component) ? $component() : $component,
            PublicationFilamentExtRegistry::getFormComponents(),
        );
        $record = $mode instanceof Publication ? $mode : null;
        $isDraftAware = $record instanceof Publication;

        return $schema
            ->components([
                Grid::make(3)
                    ->schema([
                        ...($lockedEntityCode
                            ? [
                                Hidden::make('entity_code')
                                    ->default($lockedEntityCode)
                                    ->dehydrated(),
                            ]
                            : [
                                Select::make('entity_code')
                                    ->label('Сущность')
                                    ->options(static fn (): array => app(PublicationFilamentAccess::class)->entityOptions())
                                    ->default(PublicationEntityRegistry::default())
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        $set('category_term_ids', []);
                                        $set('tag_term_ids', []);
                                    }),
                            ]),

                        TextInput::make('slug')
                            ->label('Слаг')
                            ->required()
                            ->maxLength(255),

                        ...($isDraftAware
                            ? [
                                Placeholder::make('draft_stale_banner')
                                    ->label('Черновик')
                                    ->content(static fn (Publication $record): string => $record->draft_stale_since === null
                                        ? 'Черновик актуален.'
                                        : 'Черновик устарел после опубликованных изменений. Перед сохранением проверьте обновленную и черновую версии.')
                                    ->visible(static fn (Publication $record): bool => $record->draft_stale_since !== null),
                                Placeholder::make('status_indicator')
                                    ->label('Статус')
                                    ->content(static fn (Publication $record): string => $record->status->value),
                            ]
                            : []),

                        DateTimePicker::make('published_at')
                            ->label('Опубликовать в')
                            ->seconds(false),
                    ]),

                Section::make('Переводы')
                    ->schema([
                        ...($isDraftAware
                            ? [
                                Tabs::make('publication_versions')
                                    ->tabs([
                                        Tabs\Tab::make('Draft')
                                            ->schema(static::translationEditorTabs()),
                                        Tabs\Tab::make('Published')
                                            ->schema(static::publishedPreviewFields($record))
                                            ->visible($record->current_payload !== null),
                                    ])
                                    ->columnSpanFull(),
                            ]
                            : [
                                Tabs::make('translations')
                                    ->tabs(static::translationTabs())
                                    ->columnSpanFull(),
                            ]),
                    ])
                    ->columnSpanFull(),

                Section::make('Таксономии')
                    ->schema([
                        SelectTree::make('category_term_ids')
                            ->label('Категории')
                            ->multiple()
                            ->query(function ($query, $get) {
                                $query = ($query ?? TaxonomyTerm::query())
                                    ->withTranslation();
                                $taxonomyId = PublicationEntityRegistry::categoryTaxonomyId((string) $get('entity_code'));

                                return $taxonomyId
                                    ? $query->where('taxonomy_id', $taxonomyId)
                                    : $query->whereRaw('1 = 0');
                            }, 'name', 'parent_id')
                            ->independent(false)
                            ->enableBranchNode()
                            ->placeholder('Сначала выберите сущность')
                            ->columnSpanFull(),

                        Select::make('tag_term_ids')
                            ->label('Теги')
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->options(function ($get): array {
                                $taxonomyId = PublicationEntityRegistry::tagTaxonomyId((string) $get('entity_code'));

                                if (! $taxonomyId) {
                                    return [];
                                }

                                return TaxonomyTerm::query()
                                    ->withTranslation()
                                    ->where('taxonomy_id', $taxonomyId)
                                    ->orderByTranslation('name')
                                    ->get()
                                    ->mapWithKeys(static fn (TaxonomyTerm $term): array => [$term->id => $term->name])
                                    ->all();
                            }),
                    ]),

                Section::make('Превью')
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('preview_image')
                            ->label('Превью-изображение')
                            ->collection('preview_image')
                            ->image()
                            ->imageEditor(),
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
                ->schema(static::translationFields($locale))
                ->columns(2),
            static::locales(),
        );
    }

    /**
     * @return array<int, TextInput|DateTimePicker|Tabs>
     */
    public static function correctionFields(): array
    {
        return [
            TextInput::make('slug')
                ->label('Slug')
                ->maxLength(255),
            DateTimePicker::make('published_at')
                ->label('Published At')
                ->rule('date')
                ->seconds(false),
            Tabs::make('correction_translations')
                ->tabs(array_map(
                    fn (string $locale): Tabs\Tab => Tabs\Tab::make(Str::upper($locale))
                        ->schema(static::correctionTranslationFields($locale))
                        ->columns(2),
                    static::locales(),
                ))
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function correctionPayloadFromData(array $data): array
    {
        $locales = [];

        foreach (static::locales() as $locale) {
            $translation = array_filter([
                'title' => $data[$locale]['title'] ?? null,
                'excerpt' => $data[$locale]['excerpt'] ?? null,
                'content' => $data[$locale]['content'] ?? null,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            if ($translation !== []) {
                $locales[$locale] = $translation;
            }
        }

        return array_filter([
            'locales' => $locales,
            'published_at' => $data['published_at'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');
    }

    /**
     * @return array<int, Tabs|TextInput|Textarea|RichEditor>
     */
    protected static function translationEditorTabs(): array
    {
        return [
            Tabs::make('translations')
                ->tabs(static::translationTabs())
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<int, TextInput|Textarea|RichEditor>
     */
    protected static function translationFields(string $locale): array
    {
        return static::payloadTranslationFields($locale, requirePrimaryLocale: true, syncSlugOnCreate: true);
    }

    /**
     * @return array<int, TextInput|Textarea|RichEditor>
     */
    protected static function correctionTranslationFields(string $locale): array
    {
        return static::payloadTranslationFields($locale, requirePrimaryLocale: false, syncSlugOnCreate: false);
    }

    /**
     * @return array<int, Tabs|Placeholder>
     */
    protected static function publishedPreviewFields(Publication $publication): array
    {
        return [
            Placeholder::make('published_preview_notice')
                ->label('Published snapshot')
                ->content('This tab shows the currently published payload while the draft tab keeps your editable state.'),
            Tabs::make('published_translations')
                ->tabs(array_map(
                    static function (string $locale) use ($publication): Tabs\Tab {
                        $translation = PublicationPayload::translation($publication->current_payload, $locale);

                        return Tabs\Tab::make(Str::upper($locale))
                            ->schema([
                                Placeholder::make('published_'.$locale.'_title')
                                    ->label('Название')
                                    ->content($translation['title'] ?? '—'),
                                Placeholder::make('published_'.$locale.'_excerpt')
                                    ->label('Короткое описание')
                                    ->content($translation['excerpt'] ?? '—'),
                            ]);
                    },
                    static::locales(),
                ))
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<string, array{title:?string,excerpt:?string,content:mixed}>
     */
    public static function translationState(?Publication $publication): array
    {
        $state = [];

        foreach (static::locales() as $locale) {
            $translation = $publication?->translate($locale);

            $state[$locale] = [
                'title' => $translation?->title,
                'excerpt' => $translation?->excerpt,
                'content' => $translation?->content,
            ];
        }

        return $state;
    }

    /**
     * @return array<int, string>
     */
    public static function locales(): array
    {
        return TranslatableLocales::editable();
    }

    public static function primaryLocale(): string
    {
        return TranslatableLocales::primary();
    }

    /**
     * @return array<int, TextInput|Textarea|RichEditor>
     */
    private static function payloadTranslationFields(
        string $locale,
        bool $requirePrimaryLocale,
        bool $syncSlugOnCreate,
    ): array {
        $isPrimaryLocale = $locale === static::primaryLocale();

        $title = TextInput::make($locale.'.title')
            ->label('Название')
            ->required($requirePrimaryLocale && $isPrimaryLocale)
            ->maxLength(255)
            ->columnSpanFull();

        if ($syncSlugOnCreate && $isPrimaryLocale) {
            $title
                ->live(onBlur: true)
                ->afterStateUpdated(
                    fn (string $operation, ?string $state, Set $set) => $operation === 'create'
                        ? $set('slug', Str::slug((string) $state))
                        : null,
                );
        }

        return [
            $title,
            Textarea::make($locale.'.excerpt')
                ->label('Короткое описание')
                ->rows(3)
                ->columnSpanFull(),
            RichEditor::make($locale.'.content')
                ->label('Контент')
                ->json()
                ->toolbarButtons([
                    'bold',
                    'italic',
                    'underline',
                    'strike',
                    'link',
                    'blockquote',
                    'bulletList',
                    'orderedList',
                    'h2',
                    'h3',
                    'table',
                ])
                ->columnSpanFull(),
        ];
    }
}
