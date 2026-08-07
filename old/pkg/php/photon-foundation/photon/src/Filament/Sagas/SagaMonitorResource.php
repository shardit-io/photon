<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Sagas;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\Sagas\Pages\ListSagas;
use Init\Photon\Filament\Sagas\Tables\SagaStartsTable;
use Init\Photon\VersionedState\Sagas\SagaStartView;
use UnitEnum;

// read-only monitor — no mutation commands
final class SagaMonitorResource extends Resource
{
    protected static ?string $model = SagaStartView::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?string $navigationLabel = 'Sagas';

    protected static string|UnitEnum|null $navigationGroup = 'Photon';

    protected static ?string $modelLabel = 'Saga';

    protected static ?string $pluralModelLabel = 'Sagas';

    private static function sagaFilamentAccess(): SagaFilamentAccess
    {
        /** @var SagaFilamentAccess $access */
        $access = app(SagaFilamentAccess::class);

        return $access;
    }

    public static function table(Table $table): Table
    {
        return SagaStartsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSagas::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return self::sagaFilamentAccess()->canManageAnySaga();
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof SagaStartView
            && self::sagaFilamentAccess()->canManageRecord($record);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canViewAny();
    }
}
