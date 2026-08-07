<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Filament\EventSourcedPages;
use Init\Photon\Filament\Releases\Pages\CreateRelease as CreateReleasePage;
use Init\Photon\Filament\Releases\Pages\EditRelease;
use Init\Photon\Filament\Releases\Pages\ListReleases;
use Init\Photon\Filament\Releases\Schemas\ReleaseForm;
use Init\Photon\Filament\Releases\Tables\ReleasesTable;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease as CancelReleaseCommand;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease as CreateReleaseCommand;
use Init\Photon\VersionedState\Releases\Commands\UpdateReleaseDetails;
use Init\Photon\VersionedState\Releases\ReleaseView;
use UnitEnum;

final class ReleaseResource extends EventSourcedResource
{
    protected static ?string $model = ReleaseView::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;

    protected static ?string $navigationLabel = 'Releases';

    protected static string|UnitEnum|null $navigationGroup = 'Photon';

    protected static ?string $modelLabel = 'Release';

    protected static ?string $pluralModelLabel = 'Releases';

    private static function releaseFilamentAccess(): ReleaseFilamentAccess
    {
        /** @var ReleaseFilamentAccess $access */
        $access = app(ReleaseFilamentAccess::class);

        return $access;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount('dependencies');
    }

    public static function form(Schema $schema): Schema
    {
        return ReleaseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReleasesTable::configure($table);
    }

    public static function eventSourcedPages(): EventSourcedPages
    {
        return EventSourcedPages::record(
            list: ListReleases::class,
            create: CreateReleasePage::class,
            edit: EditRelease::class,
        );
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new CreateReleaseCommand(
            aggregateId: $newId,
            name: (string) ($data['name'] ?? ''),
            dependsOnReleaseIds: array_values($data['depends_on_release_ids'] ?? []),
        );
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new UpdateReleaseDetails(
            aggregateId: (string) $record->getKey(),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $record->aggregate_version ?? 0),
            name: (string) ($data['name'] ?? $record->name),
            dependsOnReleaseIds: array_values($data['depends_on_release_ids'] ?? []),
        );
    }

    public static function commandForDelete(Model $record): Command
    {
        return new CancelReleaseCommand(
            aggregateId: (string) $record->getKey(),
            expectedAggregateVersion: (int) ($record->aggregate_version ?? 0),
        );
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return static::releaseFilamentAccess()->canManageAnyRelease();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof ReleaseView
            && static::releaseFilamentAccess()->canManageRecord($record);
    }

    public static function canView(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function readYourWritesSurface(): string
    {
        return 'photon.release.detail';
    }
}
