<?php

namespace Init\Seo\Filament\Components;

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoMediaCollection;
use Init\Seo\Enums\SeoValueAction;
use Init\Seo\Models\SeoMetaGlobalTemplate;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;

class SeoMetaSchema
{
    public static function make(
        string $relationship = 'seoMeta',
        ?string $resourceType = null,
        ?callable $scopeResolver = null,
    ): Group
    {
        return Group::make()
            ->relationship($relationship)
            ->schema(array_merge(
                self::settingsSections(
                    $resourceType,
                    includeLocale: true,
                    scopeResolver: $scopeResolver,
                ),
                self::metaSections(),
            ))
            ->columnSpanFull();
    }

    /**
     * @return array<int, Component>
     */
    public static function templateSections(
        bool $includeTemplateSelector = false,
        ?string $resourceType = null,
        bool $includeGlobalTemplateSelector = false,
        ?callable $scopeResolver = null,
    ): array {
        return array_merge(
            self::settingsSections(
                $resourceType,
                includeLocale: false,
                includeTemplateSelector: $includeTemplateSelector,
                includeGlobalTemplateSelector: $includeGlobalTemplateSelector,
                scopeResolver: $scopeResolver,
            ),
            self::metaSections(),
        );
    }

    /**
     * @return array<int, Component>
     */
    public static function metaSections(): array
    {
        return [
            Section::make('Основные поля')
                ->schema([
                    ...self::textField('title', 'Title'),
                    ...self::textareaField('description', 'Description'),
                    TextInput::make('description_max_length')
                        ->label('Description max length')
                        ->helperText('Мягкая обрезка description по ближайшему пробелу. Поддерживает Twig.')
                        ->placeholder('Например: 300 или {{ seo_extra_fields.limit }}'),
                ])
                ->columns(3),

            Section::make('Дополнительные поля')
                ->schema([
                    TagsInput::make('keywords')
                        ->label('Keywords')
                        ->placeholder('Добавьте ключевые слова')
                        ->distinct()
                        ->columnSpan(2),
                    Select::make('keywords_action')
                        ->label('Действие для Keywords')
                        ->options(self::arrayActionOptions())
                        ->default(SeoArrayAction::Add->value),
                    TextInput::make('canonical_url')
                        ->label('Canonical URL')
                        ->columnSpan(2),
                    Select::make('canonical_url_action')
                        ->label('Canonical URL Action')
                        ->options(self::valueActionOptions())
                        ->default(SeoValueAction::Embedded->value),
                    TextInput::make('robots')
                        ->label('Robots')
                        ->columnSpan(2),
                    Select::make('robots_action')
                        ->label('Robots Action')
                        ->options(self::valueActionOptions())
                        ->default(SeoValueAction::Embedded->value),
                    Textarea::make('json_ld')
                        ->label('JSON-LD')
                        ->rows(8)
                        ->helperText('Вставьте валидный JSON. Поддерживается Twig.')
                        ->formatStateUsing(fn (mixed $state): ?string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : null)
                        ->dehydrateStateUsing(fn (?string $state): ?array => blank($state) ? null : json_decode($state, true))
                        ->rule('json')
                        ->columnSpan(2),
                    Select::make('json_ld_action')
                        ->label('JSON-LD Action')
                        ->options(self::arrayActionOptions())
                        ->default(SeoArrayAction::Add->value),
                ])
                ->columns(3),

            Section::make('Open Graph')
                ->schema([
                    ...self::textField('og_title', 'OG Title'),
                    ...self::textareaField('og_description', 'OG Description'),
                    Grid::make(3)->schema([
                        TextInput::make('og_type')
                            ->label('OG Type')
                            ->columnSpan(2),
                        Select::make('og_type_action')
                            ->label('OG Type Action')
                            ->options(self::valueActionOptions())
                            ->default(SeoValueAction::Embedded->value),
                        TextInput::make('og_url')
                            ->label('OG URL')
                            ->columnSpan(2),
                        Select::make('og_url_action')
                            ->label('OG URL Action')
                            ->options(self::valueActionOptions())
                            ->default(SeoValueAction::Embedded->value),
                        SpatieMediaLibraryFileUpload::make('og_image')
                            ->label('OG Image')
                            ->collection(SeoMediaCollection::OgImage->value)
                            ->image()
                            ->imageEditor()
                            ->columnSpan(2),
                        Select::make('og_image_action')
                            ->label('OG Image Action')
                            ->options(self::mediaActionOptions())
                            ->default(SeoMediaAction::ResourceOrEmbedded->value),
                    ]),
                ])
                ->columns(3),

            Section::make('Twitter')
                ->schema([
                    ...self::textField('twitter_title', 'Twitter Title'),
                    ...self::textareaField('twitter_description', 'Twitter Description'),
                    SpatieMediaLibraryFileUpload::make('twitter_image')
                        ->label('Twitter Image')
                        ->collection(SeoMediaCollection::TwitterImage->value)
                        ->image()
                        ->imageEditor()
                        ->columnSpan(2),
                    Select::make('twitter_image_action')
                        ->label('Twitter Image Action')
                        ->options(self::mediaActionOptions())
                        ->default(SeoMediaAction::ResourceOrEmbedded->value),
                ])
                ->columns(3),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function settingsSections(
        ?string $resourceType = null,
        bool $includeLocale = true,
        bool $includeTemplateSelector = true,
        bool $includeGlobalTemplateSelector = false,
        ?callable $scopeResolver = null,
    ): array {
        $schema = [];

        if ($includeTemplateSelector) {
            $schema[] = Select::make('seo_meta_resource_template_id')
                ->label('Шаблон ресурса')
                ->options(function (?Model $record, Get $get) use ($resourceType, $scopeResolver): array {
                    return self::resourceTemplateResolver()->optionsForResourceType(
                        $resourceType,
                        self::resolveScopes($scopeResolver, $record, $get),
                    );
                })
                ->searchable()
                ->preload()
                ->default(function (?Model $record, Get $get) use ($resourceType, $scopeResolver): ?string {
                    return self::resourceTemplateResolver()->defaultTemplateIdForResourceType(
                        $resourceType,
                        self::resolveScopes($scopeResolver, $record, $get),
                    );
                })
                ->placeholder('Не использовать шаблон')
                ->columnSpan(2);
        }

        if ($includeGlobalTemplateSelector) {
            $schema[] = Select::make('seo_meta_global_template_id')
                ->label('Глобальный шаблон')
                ->relationship('globalTemplate', 'name')
                ->searchable()
                ->preload()
                ->placeholder('Не использовать глобальный шаблон')
                ->columnSpan(2);
        }

        if ($includeLocale) {
            $schema[] = TextInput::make('locale')
                ->label('Локаль')
                ->placeholder('ru, en');
        }

        $schema[] = TextInput::make('priority')
            ->label('Priority')
            ->columnSpan(2);

        $schema[] = Select::make('priority_action')
            ->label('Priority Action')
            ->options(self::valueActionOptions())
            ->default(SeoValueAction::Embedded->value);

        return [
            Section::make('Настройки')
                ->schema($schema)
                ->columns(3),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function textField(string $field, string $label): array
    {
        return [
            TextInput::make($field)
                ->label($label)
                ->columnSpan(2),
            Select::make("{$field}_action")
                ->label("{$label} Action")
                ->options(self::valueActionOptions())
                ->default(SeoValueAction::Embedded->value),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function textareaField(string $field, string $label): array
    {
        return [
            Textarea::make($field)
                ->label($label)
                ->rows(4)
                ->columnSpan(2),
            Select::make("{$field}_action")
                ->label("{$label} Action")
                ->options(self::valueActionOptions())
                ->default(SeoValueAction::Embedded->value),
        ];
    }

    public static function resourceTemplateHeaderSection(): Section
    {
        return Section::make('Шаблон ресурса')
            ->schema([
                TextInput::make('name')
                    ->label('Название')
                    ->required(),
                TextInput::make('code')
                    ->label('Код')
                    ->required()
                    ->unique(ignoreRecord: true),
                TextInput::make('resource_type')
                    ->label('Класс ресурса')
                    ->required()
                    ->placeholder('App\\Models\\Post'),
                Select::make('seo_meta_global_template_id')
                    ->label('Глобальный шаблон')
                    ->options(fn (): array => SeoMetaGlobalTemplate::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->preload(),
                TextInput::make('scope_key')
                    ->label('Scope key')
                    ->placeholder('taxonomy_code, entity_code'),
                TextInput::make('scope_value')
                    ->label('Scope value')
                    ->placeholder('blog, publication_blog_categories'),
                Checkbox::make('is_default')
                    ->label('Шаблон по умолчанию'),
            ])
            ->columns(3);
    }

    public static function globalTemplateHeaderSection(): Section
    {
        return Section::make('Глобальный шаблон')
            ->schema([
                TextInput::make('name')
                    ->label('Название')
                    ->required(),
                TextInput::make('code')
                    ->label('Код')
                    ->required()
                    ->unique(ignoreRecord: true),
                Checkbox::make('is_default')
                    ->label('Шаблон по умолчанию'),
            ])
            ->columns(2);
    }

    public static function seoPageHeaderSection(): Section
    {
        return Section::make('SEO страница')
            ->schema([
                TextInput::make('path')
                    ->label('Path')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->placeholder('/about'),
                Checkbox::make('include_in_sitemap')
                    ->label('Включать в sitemap')
                    ->default(true),
            ])
            ->columns(2);
    }

    private static function valueActionOptions(): array
    {
        return [
            SeoValueAction::Embedded->value => 'Embedded',
            SeoValueAction::Force->value => 'Force',
        ];
    }

    private static function arrayActionOptions(): array
    {
        return [
            SeoArrayAction::Add->value => 'Add',
            SeoArrayAction::Replace->value => 'Replace',
        ];
    }

    private static function mediaActionOptions(): array
    {
        return [
            SeoMediaAction::Force->value => 'Force',
            SeoMediaAction::Resource->value => 'Resource',
            SeoMediaAction::ResourceOrEmbedded->value => 'Resource or Embedded',
        ];
    }

    protected static function resourceTemplateResolver(): SeoMetaResourceTemplateResolver
    {
        return app(SeoMetaResourceTemplateResolver::class);
    }

    /**
     * @return array<int, \Init\Seo\Data\SeoResourceTemplateScope>
     */
    protected static function resolveScopes(?callable $scopeResolver, ?Model $record, Get $get): array
    {
        if (! is_callable($scopeResolver)) {
            return [];
        }

        return self::resourceTemplateResolver()->normalizeScopes(
            $scopeResolver($record, $get),
        );
    }
}
