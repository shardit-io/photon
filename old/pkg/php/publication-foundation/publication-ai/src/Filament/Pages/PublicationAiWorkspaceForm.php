<?php

namespace Init\PublicationAi\Filament\Pages;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Support\PublicationAiConfig;

class PublicationAiWorkspaceForm
{
    public static function configure(Schema $schema, Publication $record): Schema
    {
        return $schema
            ->statePath('data')
            ->model($record)
            ->components([
                Tabs::make('Параметры генерации')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Основа')
                            ->schema([
                                Grid::make([
                                    'default' => 1,
                                    'md' => 2,
                                    'xl' => 4,
                                ])
                                    ->schema([
                                        Select::make('locale')
                                            ->label('Язык')
                                            ->options(app(PublicationAiConfig::class)->editableLocaleOptions())
                                            ->required(),

                                        Select::make('temperament')
                                            ->label('Темперамент')
                                            ->options([
                                                'precise' => 'Точный',
                                                'balanced' => 'Сбалансированный',
                                                'creative' => 'Креативный',
                                                'analytical' => 'Аналитичный',
                                                'editorial' => 'Редакторский',
                                            ])
                                            ->required(),

                                        TextInput::make('target_word_count')
                                            ->label('Объем слов')
                                            ->numeric()
                                            ->required(),

                                        TextInput::make('desired_section_count')
                                            ->label('Секций')
                                            ->numeric()
                                            ->required(),

                                        Select::make('outline_target')
                                            ->label('Модель outline')
                                            ->options(app(PublicationAiConfig::class)->targetOptions())
                                            ->searchable()
                                            ->required(),

                                        Select::make('section_target')
                                            ->label('Модель секций')
                                            ->options(app(PublicationAiConfig::class)->targetOptions())
                                            ->searchable()
                                            ->required(),

                                        Toggle::make('include_introduction')
                                            ->label('Добавить вступление')
                                            ->inline(false),

                                        Toggle::make('include_conclusion')
                                            ->label('Добавить заключение')
                                            ->inline(false),
                                    ]),
                            ]),

                        Tab::make('Подача')
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        TextInput::make('tone')
                                            ->label('Тональность')
                                            ->columnSpanFull(),

                                        TextInput::make('brand_voice')
                                            ->label('Голос бренда')
                                            ->columnSpanFull(),

                                        TagsInput::make('seo_keywords')
                                            ->label('SEO-ключи')
                                            ->columnSpanFull(),

                                        TagsInput::make('constraints')
                                            ->label('Ограничения')
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tab::make('Контекст')
                            ->schema([
                                Section::make('Контекст публикации')
                                    ->compact()
                                    ->schema([
                                        Textarea::make('objective')
                                            ->label('Цель материала')
                                            ->rows(3),

                                        Textarea::make('audience')
                                            ->label('Целевая аудитория')
                                            ->rows(3),

                                        Textarea::make('call_to_action')
                                            ->label('Желаемый CTA')
                                            ->rows(3),

                                        Textarea::make('source_notes')
                                            ->label('Исходные заметки')
                                            ->rows(5),

                                        Textarea::make('additional_instructions')
                                            ->label('Дополнительные инструкции')
                                            ->rows(4),
                                    ])
                                    ->columns(1),
                            ]),
                    ])
                    ->contained(false),
            ]);
    }
}
