<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SeoMetaResourceTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Название')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('Код')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('resource_type')
                    ->label('Resource')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('scope_key')
                    ->label('Scope key')
                    ->toggleable(),
                TextColumn::make('scope_value')
                    ->label('Scope value')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('globalTemplate.name')
                    ->label('Глобальный шаблон')
                    ->toggleable(),
                IconColumn::make('is_default')
                    ->label('Default')
                    ->boolean(),
                TextColumn::make('metas_count')
                    ->label('SEO записей')
                    ->counts('metas'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
