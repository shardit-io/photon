<?php

namespace Init\Review\Filament\Resources\Reviews\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Set;
use Init\Review\Enums\ReviewStatus;
use Init\Review\Support\ReviewSubjectRegistry;

class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return static::configureForSubject($schema);
    }

    public static function configureForSubject(
        Schema $schema,
        ?string $subjectType = null,
        string|int|null $subjectId = null,
    ): Schema
    {
        $isSubjectLocked = filled($subjectType) && filled($subjectId);

        return $schema
            ->components([
                Grid::make(2)
                    ->schema([
                        ...($isSubjectLocked
                            ? [
                                Hidden::make('subject_type')
                                    ->default($subjectType)
                                    ->dehydrated(),

                                Hidden::make('subject_id')
                                    ->default((string) $subjectId)
                                    ->dehydrated(),
                            ]
                            : [
                                Select::make('subject_type')
                                    ->label('Тип объекта')
                                    ->options(app(ReviewSubjectRegistry::class)->options())
                                    ->default($subjectType ?? request()->query('subject_type'))
                                    ->required()
                                    ->live()
                                    ->native(false)
                                    ->afterStateUpdated(fn (Set $set) => $set('subject_id', null)),

                                Select::make('subject_id')
                                    ->label('Объект')
                                    ->default($subjectId ?? request()->query('subject_id'))
                                    ->required()
                                    ->native(false)
                                    ->searchable()
                                    ->preload()
                                    ->options(fn ($get): array => app(ReviewSubjectRegistry::class)->recordOptions((string) $get('subject_type'))),
                            ]),

                        TextInput::make('author_name')
                            ->label('Автор')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('author_email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),

                        TextInput::make('title')
                            ->label('Заголовок')
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Select::make('rating')
                            ->label('Оценка')
                            ->options(static::ratingOptions())
                            ->required()
                            ->native(false),

                        Select::make('status')
                            ->label('Статус')
                            ->options(ReviewStatus::options())
                            ->default(ReviewStatus::DRAFT->value)
                            ->required()
                            ->native(false),

                        DateTimePicker::make('published_at')
                            ->label('Опубликовать в')
                            ->seconds(false),

                        Textarea::make('content')
                            ->label('Текст')
                            ->required()
                            ->rows(8)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    protected static function ratingOptions(): array
    {
        $min = (int) config('review.ratings.min', 1);
        $max = (int) config('review.ratings.max', 5);

        $options = [];

        for ($rating = $max; $rating >= $min; $rating--) {
            $options[$rating] = (string) $rating;
        }

        return $options;
    }
}
