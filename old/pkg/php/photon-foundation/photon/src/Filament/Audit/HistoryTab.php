<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Livewire\Attributes\Locked;
use UnitEnum;

class HistoryTab extends Page implements HasTable
{
    use DispatchesEventSourcedMutations;
    use InteractsWithRecord;
    use Tables\Concerns\InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'History';

    protected static ?string $title = 'History';

    public const DEFAULT_HISTORY_ROWS = 50;

    public const HISTORY_ROWS_INCREMENT = 50;

    public const MAX_HISTORY_ROWS = 200;

    #[Locked]
    public int $visibleRevisionCount = self::DEFAULT_HISTORY_ROWS;

    /**
     * @var list<array<string, mixed>>|null
     */
    private ?array $historyRowsCache = null;

    private ?int $historyCountCache = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $versionStateCache = null;

    public function mount(int|string|null $record = null): void
    {
        $this->record = $this->resolveRecord(static::resolvedHistoryRecordKey($record));
        $this->visibleRevisionCount = $this->normalizeVisibleRevisionCount($this->visibleRevisionCount);

        $this->primeExpectedAggregateVersion($this->currentAuthorizedRecord());
    }

    public function hydrate(): void
    {
        $this->currentAuthorizedRecord();
    }

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;
        $resource = static::getResource();

        if (! $record instanceof Model) {
            return true;
        }

        return $resource::canView($record) || $resource::canEdit($record);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedTable::make(),
            ]);
    }

    public function getBreadcrumb(): string
    {
        return 'History';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('loadOlderRevisions')
                ->label('Load older revisions')
                ->visible(fn (): bool => $this->historyCount() > $this->visibleRevisionCount())
                ->action(fn (): mixed => $this->loadOlderRevisions()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => collect($this->historyRows())
                ->mapWithKeys(fn (array $row): array => [(string) $row['key'] => $row])
                ->all())
            ->paginated(false)
            ->defaultSort('recorded_at', 'desc')
            ->emptyStateHeading('No history yet')
            ->modelLabel('event')
            ->pluralModelLabel('events')
            ->columns([
                Tables\Columns\TextColumn::make('label')
                    ->label('Event')
                    ->html()
                    ->formatStateUsing(fn (string $state, array $record): string => sprintf(
                        '<span id="event-%1$s"></span><span>%2$s</span>',
                        e((string) $record['event_id']),
                        e($state),
                    ))
                    ->description(fn (array $record): ?string => $this->eventDescription($record)),
                Tables\Columns\TextColumn::make('aggregate_version')
                    ->label('Version')
                    ->badge(),
                Tables\Columns\TextColumn::make('recorded_at')
                    ->label('Recorded')
                    ->since(),
                Tables\Columns\TextColumn::make('actor')
                    ->label('Actor')
                    ->html()
                    ->formatStateUsing(fn (?string $state, array $record): HtmlString => $this->actorLink($state, $record)),
                Tables\Columns\TextColumn::make('corrects_event_id')
                    ->label('Correction chain')
                    ->html()
                    ->formatStateUsing(fn (mixed $state, array $record) => CorrectionChainView::forHistoryRow(
                        row: $record,
                        visibleRows: $this->historyRows(),
                    )->toHtmlString()),
                Tables\Columns\TextColumn::make('restored_from')
                    ->label('Restore provenance')
                    ->html()
                    ->formatStateUsing(fn (?string $state): ?string => $state === null
                        ? null
                        : sprintf('<a href="#event-%1$s">Restored from %1$s</a>', e($state)))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('correlation_id')
                    ->label('Correlation')
                    ->html()
                    ->formatStateUsing(fn (?string $state, array $record): HtmlString => $this->correlationLink($state, $record)),
            ])
            ->recordActions([
                ...$this->historyTabConfig()->resolveRowActions($this),
                Action::make('inspectChain')
                    ->label('Inspect chain')
                    ->icon(Heroicon::OutlinedShare)
                    ->slideOver()
                    ->modalHeading(fn (array $record): string => sprintf('Chain inspection · %s', (string) $record['event_type']))
                    ->modalSubmitAction(false)
                    ->modalContent(fn (array $record) => CausationChainView::make(
                        app(AuditQuery::class)->inspect((string) $record['event_id']),
                    )->render()),
                Action::make('traceCorrelation')
                    ->label('Trace correlation')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (array $record): bool => is_string($record['correlation_id'] ?? null) && $record['correlation_id'] !== '')
                    ->url(fn (array $record): string => PerCorrelationTreeView::url(
                        correlation_id: (string) $record['correlation_id'],
                        event_id: (string) $record['event_id'],
                    )),
            ]);
    }

    public function loadOlderRevisions(): void
    {
        $this->currentAuthorizedRecord();
        $this->visibleRevisionCount = $this->normalizeVisibleRevisionCount(
            $this->visibleRevisionCount() + self::HISTORY_ROWS_INCREMENT,
        );
        $this->forgetHistoryCache();
    }

    protected function currentAuthorizedRecord(): Model
    {
        $recordKey = $this->record instanceof Model
            ? $this->record->getKey()
            : $this->record;
        $record = $this->resolveRecord($recordKey);
        $this->record = $record;
        $resource = static::getResource();

        if (! ($resource::canView($record) || $resource::canEdit($record))) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel($this->getModel(), [$record->getKey()]);
        }

        return $record;
    }

    protected function reloadExpectedAggregateVersion(Model $record, ?string $scope = null): int
    {
        $state = $this->resolvedVersionState($record);

        if ($state === []) {
            return parent::reloadExpectedAggregateVersion($record, $scope);
        }

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            $scope,
            $state,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function eventSourcedFormStateMetadata(Model $record, array $data = []): array
    {
        return $this->resolvedVersionState($record);
    }

    protected function forgetHistoryCache(): void
    {
        $this->historyRowsCache = null;
        $this->historyCountCache = null;
        $this->versionStateCache = null;

        if (method_exists($this, 'flushCachedTableRecords')) {
            $this->flushCachedTableRecords();
        }
    }

    protected function visibleRevisionCount(): int
    {
        return $this->visibleRevisionCount;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    protected function eventDescription(array $record): ?string
    {
        $parts = array_values(array_filter([
            $record['event_type'] ?? null,
            $record['command_id'] ?? null,
        ], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    protected function actorLink(?string $state, array $record): HtmlString
    {
        $label = $state ?? 'System';
        $mode = ($record['actor_raw'] ?? null) === null ? 'system' : 'match';
        $url = PerActorView::url(
            actor_mode: $mode,
            actor_value: is_string($record['actor_raw'] ?? null) ? $record['actor_raw'] : null,
            actor_type: is_string($record['actor_type'] ?? null) ? $record['actor_type'] : null,
            actor_id: is_string($record['actor_id'] ?? null) ? $record['actor_id'] : null,
            actor_label: is_string($record['actor_label'] ?? null) ? $record['actor_label'] : $label,
        );

        return new HtmlString(sprintf('<a href="%s" class="text-primary-700 underline">%s</a>', e($url), e($label)));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    protected function correlationLink(?string $state, array $record): HtmlString
    {
        if (! is_string($state) || $state === '') {
            return new HtmlString('<span class="text-gray-500">—</span>');
        }

        $url = PerCorrelationTreeView::url(
            correlation_id: $state,
            event_id: is_string($record['event_id'] ?? null) ? $record['event_id'] : null,
        );

        return new HtmlString(sprintf('<a href="%s" class="text-primary-700 underline">%s</a>', e($url), e($state)));
    }

    private static function resolvedHistoryRecordKey(int|string|null $record): int|string
    {
        if ($record !== null) {
            return $record;
        }

        $resource = static::getResource();
        $pages = $resource::eventSourcedPages();

        if ($pages->singletonRecord !== null) {
            return $pages->singletonRecord;
        }

        throw new \LogicException(sprintf(
            'History page [%s] requires a record parameter for resource [%s].',
            static::class,
            $resource,
        ));
    }

    private function normalizeVisibleRevisionCount(int $count): int
    {
        return max(1, min(self::MAX_HISTORY_ROWS, $count));
    }

    private function primeExpectedAggregateVersion(Model $record, ?string $scope = null): ?int
    {
        $state = $this->resolvedVersionState($record);

        if ($state === []) {
            return null;
        }

        return $this->eventSourcedFormState()->storeExpectedAggregateVersion(
            $this,
            $record,
            (int) $state['expected_aggregate_version'],
            $scope,
            $state,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function historyRows(): array
    {
        if ($this->historyRowsCache !== null) {
            return $this->historyRowsCache;
        }

        $record = $this->currentAuthorizedRecord();
        $entries = app(AuditQuery::class)
            ->search(new AuditCriteria(
                aggregateType: static::getResource()::fileUploadAggregateType(),
                aggregateId: (string) $record->getKey(),
            ))
            ->limit($this->visibleRevisionCount())
            ->get();
        $correctedTargets = [];

        $rows = $entries
            ->map(function (AuditEntry $entry) use ($record, &$correctedTargets): array {
                $row = [
                    'key' => (string) $entry->event_id,
                    'event_id' => (string) $entry->event_id,
                    'event_type' => (string) $entry->event_type,
                    'label' => class_basename((string) $entry->event_type),
                    'aggregate_version' => (int) $entry->aggregate_version,
                    'recorded_at' => (string) $entry->recorded_at,
                    'actor' => $entry->actor_display,
                    'actor_raw' => $entry->actor_raw,
                    'actor_type' => $entry->actor_type,
                    'actor_id' => $entry->actor_id,
                    'actor_label' => $entry->actor_label,
                    'is_correction' => $entry->is_correction_flag,
                    'is_legacy_imported' => $entry->is_legacy_imported_flag,
                    'corrects_event_id' => $entry->corrects_event_id,
                    'is_corrected_target' => false,
                    'restored_from' => is_string($entry->metadata['restored_from'] ?? null) ? $entry->metadata['restored_from'] : null,
                    'correlation_id' => $entry->correlation_id,
                    'command_id' => $entry->command_id,
                    'causation_id' => $entry->causation_id,
                    'parent_event_id' => is_string($entry->metadata['parent_event_id'] ?? null) ? $entry->metadata['parent_event_id'] : null,
                    'release_id' => is_string($entry->release_id ?? null) ? $entry->release_id : null,
                    'operation_id' => is_string($entry->operation_id ?? null) ? $entry->operation_id : null,
                    'is_restorable' => false,
                    'is_correctable' => false,
                ];

                if (is_string($entry->corrects_event_id) && $entry->corrects_event_id !== '') {
                    $correctedTargets[$entry->corrects_event_id] = true;
                }

                return $this->historyTabConfig()->decorateResolvedRow($row, $entry, $record, $this);
            })
            ->all();

        $rows = array_map(function (array $row) use ($correctedTargets): array {
            $eventId = (string) ($row['event_id'] ?? '');
            $row['is_corrected_target'] = isset($correctedTargets[$eventId]);

            return $row;
        }, $rows);

        return $this->historyRowsCache = $this->historyTabConfig()->decorateResolvedRows($rows, $record, $this);
    }

    private function historyCount(): int
    {
        if ($this->historyCountCache !== null) {
            return $this->historyCountCache;
        }

        $record = $this->currentAuthorizedRecord();

        return $this->historyCountCache = app(AuditQuery::class)
            ->search(new AuditCriteria(
                aggregateType: static::getResource()::fileUploadAggregateType(),
                aggregateId: (string) $record->getKey(),
            ))
            ->count();
    }

    private function historyTabConfig(): HistoryTabConfig
    {
        /** @var class-string<EventSourcedResource> $resource */
        $resource = static::getResource();

        return $resource::historyTab();
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvedVersionState(Model $record): array
    {
        return $this->versionStateCache
            ??= $this->historyTabConfig()->resolveVersionState($record, $this);
    }
}
