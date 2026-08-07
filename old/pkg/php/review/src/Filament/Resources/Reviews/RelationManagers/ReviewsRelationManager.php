<?php

namespace Init\Review\Filament\Resources\Reviews\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Init\Review\Filament\Resources\Reviews\Schemas\ReviewForm;
use Init\Review\Filament\Resources\Reviews\Tables\ReviewsTable;

abstract class ReviewsRelationManager extends RelationManager
{
    protected static string $relationship = 'reviews';

    protected static ?string $title = 'Отзывы';

    abstract protected static function getSubjectType(): string;

    public function form(Schema $schema): Schema
    {
        return ReviewForm::configureForSubject(
            $schema,
            subjectType: static::getSubjectType(),
            subjectId: (string) $this->getOwnerRecord()->getKey(),
        );
    }

    public function table(Table $table): Table
    {
        return ReviewsTable::configureForRelationManager($table)
            ->headerActions([
                CreateAction::make()
                    ->label('Создать отзыв')
                    ->mutateDataUsing(fn (array $data): array => [
                        ...$data,
                        'subject_type' => static::getSubjectType(),
                        'subject_id' => (string) $this->getOwnerRecord()->getKey(),
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->{static::getRelationshipName()}()->count();
    }
}
