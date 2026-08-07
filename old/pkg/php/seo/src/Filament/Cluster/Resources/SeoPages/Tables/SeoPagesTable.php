<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SeoPagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('path')
                    ->label('Path')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('include_in_sitemap')
                    ->label('Sitemap')
                    ->boolean(),
                TextColumn::make('seoMeta.title')
                    ->label('Title')
                    ->limit(60),
                TextColumn::make('updated_at')
                    ->label('Обновлено')
                    ->since()
                    ->sortable(),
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
