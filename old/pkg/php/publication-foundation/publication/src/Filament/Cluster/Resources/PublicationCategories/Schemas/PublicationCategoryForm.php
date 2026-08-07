<?php

namespace Init\Publication\Filament\Cluster\Resources\PublicationCategories\Schemas;

use CodeWithDennis\FilamentSelectTree\SelectTree;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Taxonomy\Ext\TaxonomyTermFilamentExtRegistry;
use Init\Taxonomy\Models\TaxonomyTerm;

class PublicationCategoryForm
{
    public static function configure(Schema $schema, ?string $lockedEntityCode = null): Schema
    {
        $extensions = array_map(
            static fn (mixed $component): mixed => is_callable($component) ? $component() : $component,
            TaxonomyTermFilamentExtRegistry::getFormComponents(),
        );

        return $schema
            ->components([
                Section::make()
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
                                    ->options(PublicationEntityRegistry::options())
                                    ->default(PublicationEntityRegistry::default())
                                    ->required()
                                    ->disabled(fn (?TaxonomyTerm $record): bool => $record !== null)
                                    ->dehydrated()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set): void {
                                        $set('parent_id', null);
                                    }),
                            ]),

                        SelectTree::make('parent_id')
                            ->query(function ($query, $get) {
                                $query = $query ?? TaxonomyTerm::query();
                                $taxonomyId = PublicationEntityRegistry::categoryTaxonomyId((string) $get('entity_code'));

                                if (! $taxonomyId) {
                                    return $query->whereRaw('1 = 0');
                                }

                                $query->where('taxonomy_id', $taxonomyId);

                                if ($id = $get('id')) {
                                    $query->where('id', '!=', $id);
                                }

                                return $query;
                            }, 'name', 'parent_id')
                            ->independent(false)
                            ->enableBranchNode()
                            ->placeholder('Выберите родителя')
                            ->label('Родительская категория')
                            ->columnSpanFull(),

                        TextInput::make('name')
                            ->label('Название')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (string $operation, ?string $state, Set $set) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),

                        TextInput::make('slug')
                            ->label('Слаг')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('sort_order')
                            ->label('Порядок')
                            ->numeric()
                            ->default(0),

                        Textarea::make('description')
                            ->label('Описание')
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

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
}
