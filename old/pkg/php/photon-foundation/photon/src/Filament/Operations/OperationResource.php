<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Operations;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\Operations\Pages\ListOperations;
use Init\Photon\Filament\Operations\Tables\OperationsTable;
use Init\Photon\VersionedState\Operations\OperationView;
use UnitEnum;

// read-only monitor — no mutation commands
final class OperationResource extends Resource
{
    protected static ?string $model = OperationView::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Operations';

    protected static string|UnitEnum|null $navigationGroup = 'Photon';

    protected static ?string $modelLabel = 'Operation';

    protected static ?string $pluralModelLabel = 'Operations';

    private static function operationFilamentAccess(): OperationFilamentAccess
    {
        /** @var OperationFilamentAccess $access */
        $access = app(OperationFilamentAccess::class);

        return $access;
    }

    public static function table(Table $table): Table
    {
        return OperationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOperations::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return self::operationFilamentAccess()->canManageAnyOperation();
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof OperationView
            && self::operationFilamentAccess()->canManageRecord($record);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canViewAny();
    }
}
