<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Init\Photon\VersionedState\Audit\AuditActorFilter;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\Audit\ComplianceExporter;
use Livewire\Attributes\Url;
use UnitEnum;

final class AuditLogPage extends Page implements Tables\Contracts\HasTable
{
    use Tables\Concerns\InteractsWithTable;

    protected static ?string $slug = 'audits';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Audit log';

    protected static string|UnitEnum|null $navigationGroup = 'Photon';

    protected static ?string $title = 'Audit log';

    protected ?string $subheading = 'Immutable Photon event history across all aggregates.';

    /**
     * @var array<string, mixed>|null
     */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    private static function auditFilamentAccess(): AuditFilamentAccess
    {
        /** @var AuditFilamentAccess $access */
        $access = app(AuditFilamentAccess::class);

        return $access;
    }

    public static function canAccess(): bool
    {
        return self::auditFilamentAccess()->canManageAnyAuditLog();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => app(AuditQuery::class)->search($this->criteria())
                ->get()
                ->mapWithKeys(fn (AuditEntry $entry): array => [(string) $entry->event_id => $entry])
                ->all())
            ->paginated(false)
            ->defaultSort('append_order', 'desc')
            ->columns([
                TextColumn::make('append_order')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('event_type')
                    ->label('Event')
                    ->description(static fn (AuditEntry $record): string => sprintf(
                        '%s · %s · v%s',
                        $record->aggregate_type,
                        $record->aggregate_id,
                        (string) $record->aggregate_version,
                    ))
                    ->wrap(),
                TextColumn::make('actor_display')
                    ->label('Actor')
                    ->url(fn (AuditEntry $record): string => PerActorView::url(
                        actor_mode: $record->actor_raw === null ? 'system' : 'match',
                        actor_value: $record->actor_raw,
                        actor_type: $record->actor_type,
                        actor_id: $record->actor_id,
                        actor_label: $record->actor_label ?? $record->actor_display,
                    ))
                    ->description(static fn (AuditEntry $record): ?string => self::actorDescription($record))
                    ->wrap(),
                IconColumn::make('is_correction_flag')
                    ->label('Correction')
                    ->boolean(),
                IconColumn::make('is_legacy_imported_flag')
                    ->label('Legacy')
                    ->boolean(),
                TextColumn::make('release_id')
                    ->label('Release')
                    ->toggleable()
                    ->wrap(),
                TextColumn::make('operation_id')
                    ->label('Operation')
                    ->toggleable()
                    ->wrap(),
                TextColumn::make('correlation_id')
                    ->label('Correlation')
                    ->url(fn (AuditEntry $record): ?string => is_string($record->correlation_id) && $record->correlation_id !== ''
                        ? PerCorrelationTreeView::url(
                            correlation_id: (string) $record->correlation_id,
                            event_id: (string) $record->event_id,
                        )
                        : null)
                    ->toggleable()
                    ->wrap(),
                TextColumn::make('parent_event_id')
                    ->label('Aggregate parent')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->wrap(),
                TextColumn::make('corrects_event_id')
                    ->label('Corrects')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->wrap(),
                TextColumn::make('effective_at')
                    ->label('Effective')
                    ->dateTime('Y-m-d H:i:s')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('recorded_at')
                    ->label('Recorded')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('text')
                    ->label('Search')
                    ->form([
                        TextInput::make('value')
                            ->label('Search')
                            ->placeholder('Actor, aggregate, event, release, operation, correlation'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Search', $data['value'] ?? null)),
                Filter::make('actor')
                    ->form([
                        TextInput::make('value')
                            ->label('Actor')
                            ->placeholder('Email, user id, label, migration:* or system'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Actor', $data['value'] ?? null)),
                Filter::make('aggregate')
                    ->form([
                        Select::make('aggregate_type')
                            ->label('Aggregate type')
                            ->options(fn (): array => AuditEntry::query()
                                ->distinct()
                                ->orderBy('aggregate_type')
                                ->pluck('aggregate_type', 'aggregate_type')
                                ->all()),
                        TextInput::make('aggregate_id')
                            ->label('Aggregate ID'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(function (array $data): array {
                        return [
                            ...self::textIndicators('Aggregate type', $data['aggregate_type'] ?? null),
                            ...self::textIndicators('Aggregate ID', $data['aggregate_id'] ?? null),
                        ];
                    }),
                Filter::make('event_type')
                    ->form([
                        Select::make('value')
                            ->label('Event type')
                            ->options(fn (): array => AuditEntry::query()
                                ->distinct()
                                ->orderBy('event_type')
                                ->pluck('event_type', 'event_type')
                                ->all()),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Event type', $data['value'] ?? null)),
                Filter::make('recorded_at')
                    ->form([
                        DatePicker::make('from')->label('Recorded from'),
                        DatePicker::make('until')->label('Recorded until'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(function (array $data): array {
                        return [
                            ...self::textIndicators('Recorded from', $data['from'] ?? null),
                            ...self::textIndicators('Recorded until', $data['until'] ?? null),
                        ];
                    }),
                Filter::make('release_id')
                    ->form([
                        TextInput::make('value')->label('Release ID'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Release', $data['value'] ?? null)),
                Filter::make('operation_id')
                    ->form([
                        TextInput::make('value')->label('Operation ID'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Operation', $data['value'] ?? null)),
                Filter::make('correlation_id')
                    ->form([
                        TextInput::make('value')->label('Correlation ID'),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::textIndicators('Correlation', $data['value'] ?? null)),
                Filter::make('is_correction')
                    ->form([
                        Select::make('value')
                            ->label('Correction')
                            ->options([
                                '1' => 'Corrections only',
                                '0' => 'Non-corrections only',
                            ]),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::booleanIndicators('Correction', $data['value'] ?? null)),
                Filter::make('is_legacy_imported')
                    ->form([
                        Select::make('value')
                            ->label('Legacy imported')
                            ->options([
                                '1' => 'Legacy imports only',
                                '0' => 'Runtime events only',
                            ]),
                    ])
                    ->query(static fn ($query) => $query)
                    ->indicateUsing(static fn (array $data): array => self::booleanIndicators('Legacy imported', $data['value'] ?? null)),
            ])
            ->filtersFormColumns(2)
            ->headerActions([
                Action::make('exportAuditCsv')
                    ->label('Export CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => $this->downloadComplianceExport('csv')),
                Action::make('exportAuditJson')
                    ->label('Export JSON')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(fn () => $this->downloadComplianceExport('json')),
                Action::make('resetAuditCriteria')
                    ->label('Reset filters')
                    ->hidden(fn (): bool => ! $this->criteria()->hasActiveFilters())
                    ->action(function (): void {
                        $this->resetAuditCriteria();
                    }),
            ])
            ->recordActions([
                Action::make('inspectChain')
                    ->label('Inspect chain')
                    ->icon(Heroicon::OutlinedShare)
                    ->slideOver()
                    ->modalHeading(fn (AuditEntry $record): string => sprintf('Chain inspection · %s', $record->event_type))
                    ->modalSubmitAction(false)
                    ->modalContent(fn (AuditEntry $record) => CausationChainView::make(
                        app(AuditQuery::class)->inspect($record),
                    )->render()),
            ])
            ->toolbarActions([])
            ->emptyStateHeading(fn (): string => $this->criteria()->hasActiveFilters()
                ? 'No audit events match the current filters'
                : 'No audit events recorded yet')
            ->emptyStateDescription(fn (): string => $this->criteria()->hasActiveFilters()
                ? 'Clear or adjust the current audit criteria to widen the result set.'
                : 'Photon will list immutable event history here once aggregates begin emitting events.');
    }

    public function resetAuditCriteria(): void
    {
        $this->tableFilters = [];
        $this->resetTable();
    }

    private function downloadComplianceExport(string $format)
    {
        /** @var ComplianceExporter $exporter */
        $exporter = app(ComplianceExporter::class);
        $export = $exporter->export($this->criteria(), $format);

        return response()->streamDownload(
            static function () use ($export): void {
                echo $export->contents();
            },
            $export->filename(),
            ['Content-Type' => $export->mimeType()],
        );
    }

    private static function actorDescription(AuditEntry $record): ?string
    {
        $parts = array_values(array_filter([
            $record->actor_type,
            $record->actor_id,
        ]));

        if ($parts === []) {
            return $record->actor_raw;
        }

        return implode(' · ', $parts);
    }

    /**
     * @return array<Indicator>
     */
    private static function textIndicators(string $label, mixed $value): array
    {
        if (! is_scalar($value)) {
            return [];
        }

        $value = trim((string) $value);

        if ($value === '') {
            return [];
        }

        return [Indicator::make(sprintf('%s: %s', $label, $value))];
    }

    /**
     * @return array<Indicator>
     */
    private static function booleanIndicators(string $label, mixed $value): array
    {
        if ($value !== '1' && $value !== '0' && $value !== 1 && $value !== 0 && $value !== true && $value !== false) {
            return [];
        }

        return [Indicator::make(sprintf('%s: %s', $label, filter_var($value, FILTER_VALIDATE_BOOL) ? 'Yes' : 'No'))];
    }

    private function criteria(): AuditCriteria
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->tableFilters ?? [];

        return new AuditCriteria(
            text: $this->filterValue($filters, 'text', 'value'),
            actor: $this->actorFilter($filters),
            aggregateType: $this->filterValue($filters, 'aggregate', 'aggregate_type'),
            aggregateId: $this->filterValue($filters, 'aggregate', 'aggregate_id'),
            eventType: $this->filterValue($filters, 'event_type', 'value'),
            recordedFrom: $this->dateValue($filters, 'recorded_at', 'from', '00:00:00.000000'),
            recordedUntil: $this->dateValue($filters, 'recorded_at', 'until', '23:59:59.999999'),
            releaseId: $this->filterValue($filters, 'release_id', 'value'),
            operationId: $this->filterValue($filters, 'operation_id', 'value'),
            correlationId: $this->filterValue($filters, 'correlation_id', 'value'),
            isCorrection: $this->booleanValue($filters, 'is_correction'),
            isLegacyImported: $this->booleanValue($filters, 'is_legacy_imported'),
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function actorFilter(array $filters): ?AuditActorFilter
    {
        $value = $this->filterValue($filters, 'actor', 'value');

        if ($value === null) {
            return null;
        }

        if (strtolower($value) === 'system') {
            return AuditActorFilter::system();
        }

        return AuditActorFilter::match(value: $value);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filterValue(array $filters, string $filter, string $field): ?string
    {
        $value = data_get($filters, sprintf('%s.%s', $filter, $field));

        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function dateValue(array $filters, string $filter, string $field, string $time): ?DateTimeImmutable
    {
        $value = $this->filterValue($filters, $filter, $field);

        if ($value === null) {
            return null;
        }

        return new DateTimeImmutable(sprintf('%s %s', $value, $time), new DateTimeZone('UTC'));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function booleanValue(array $filters, string $filter): ?bool
    {
        $value = data_get($filters, sprintf('%s.value', $filter));

        return match ($value) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };
    }
}
