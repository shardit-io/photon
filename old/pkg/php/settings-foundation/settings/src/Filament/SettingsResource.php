<?php

declare(strict_types=1);

namespace Init\Settings\Filament;

use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\Audit\HistoryTabConfig;
use Init\Photon\Filament\EventSourcedPages;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Command;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\SaveSettings;
use Init\Settings\Filament\Pages\EditSettings;
use Init\Settings\Filament\Pages\SettingsRevisionHistory;
use Init\Settings\Models\SettingsView;
use Init\Settings\Support\SettingsPayload;

class SettingsResource extends EventSourcedResource
{
    protected static ?string $model = SettingsView::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $modelLabel = 'Settings';

    protected static ?string $pluralModelLabel = 'Settings';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereKey(Settings::DEFAULT_ID);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payload')
                ->schema([
                    Textarea::make('payload_json')
                        ->label('Settings payload JSON')
                        ->rows(30)
                        ->required(),
                ]),
        ]);
    }

    public static function eventSourcedPages(): EventSourcedPages
    {
        return EventSourcedPages::singleton(
            edit: EditSettings::class,
            record: Settings::DEFAULT_ID,
            history: SettingsRevisionHistory::class,
        );
    }

    public static function historyTab(): HistoryTabConfig
    {
        return HistoryTabConfig::make()
            ->versionState(fn (SettingsView $record): array => app(SettingsEventQuery::class)->editorState($record))
            ->decorateRow(function (array $row, AuditEntry $entry): array {
                return [
                    ...$row,
                    'label' => SettingsEventQuery::labelForHistoryEvent((string) $entry->event_type),
                    'is_restorable' => in_array((string) $entry->event_type, SettingsEventQuery::RESTORABLE_EVENT_TYPES, true),
                    'is_correctable' => in_array((string) $entry->event_type, SettingsEventQuery::CORRECTABLE_EVENT_TYPES, true),
                ];
            })
            ->rowActions(fn ($page): array => [
                \Filament\Actions\Action::make('restore')
                    ->label('Restore')
                    ->visible(fn (array $record): bool => (bool) ($record['is_restorable'] ?? false))
                    ->action(function (array $record) use ($page): void {
                        if (method_exists($page, 'restoreRevision')) {
                            $page->restoreRevision((string) $record['event_id']);
                        }
                    }),
                \Filament\Actions\Action::make('correct')
                    ->label('Correct')
                    ->visible(fn (array $record): bool => (bool) ($record['is_correctable'] ?? false))
                    ->schema([
                        \Filament\Forms\Components\Textarea::make('payload_json')
                            ->label('Replacement payload JSON')
                            ->rows(20)
                            ->required()
                            ->default(fn (): string => '{}'),
                        \Filament\Forms\Components\Textarea::make('reason')
                            ->label('Reason')
                            ->rows(3)
                            ->required(),
                    ])
                    ->action(function (array $record, array $data) use ($page): void {
                        if (method_exists($page, 'correctRevision')) {
                            $page->correctRevision((string) $record['event_id'], $data);
                        }
                    }),
            ]);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public static function getNavigationUrl(array $parameters = []): string
    {
        return static::getUrl('edit', $parameters);
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new SaveSettings(
            aggregateId: Settings::DEFAULT_ID,
            payload: static::payloadFromData($data),
            expectedAggregateVersion: 0,
        );
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new SaveSettings(
            aggregateId: (string) $record->getKey(),
            payload: static::payloadFromData($data),
            expectedAggregateVersion: (int) ($data['expected_aggregate_version'] ?? $record->current_aggregate_version ?? $record->version ?? 0),
        );
    }

    public static function commandForDelete(Model $record): Command
    {
        throw new \LogicException('Settings are a singleton and cannot be deleted.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function payloadFromData(array $data): array
    {
        $raw = $data['payload_json'] ?? '{}';
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Settings payload JSON must decode to an object.');
        }

        return SettingsPayload::normalize($decoded);
    }
}
