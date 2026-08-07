<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Init\Photon\Filament\Audit\AuditFilamentAccess;
use Init\Photon\Filament\Operations\OperationResource;
use Init\Photon\VersionedState\Audit\AuditActorFilter;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;
use Init\Photon\VersionedState\Sagas\SagaInspectionQuery;
use Livewire\Attributes\Url;
use UnitEnum;

final class EventStreamViewer extends \Filament\Pages\Page
{
    use BuildsFallbackDebugUrl;

    private const PAGE_SIZE = 25;

    protected static ?string $slug = 'debug/events';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Event stream';

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Event stream';

    protected ?string $subheading = 'Append-order tailing for Photon audit history.';

    #[Url(as: 'filters')]
    public ?array $filters = null;

    #[Url(as: 'after')]
    public ?string $after = null;

    #[Url(as: 'highlight_event_id')]
    public ?string $highlightEventId = null;

    public static function canAccess(): bool
    {
        return app(AuditFilamentAccess::class)->canManageAnyAuditLog();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    public static function url(?array $filters = null, ?string $after = null, ?string $highlight_event_id = null): string
    {
        $parameters = [
            'filters' => $filters,
            'after' => $after,
            'highlight_event_id' => $highlight_event_id,
        ];

        try {
            return static::getUrl($parameters);
        } catch (\Throwable) {
            return static::fallbackUrl('/debug/events', $parameters);
        }
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/event-stream-viewer.blade.php', [
            'page' => $this,
            'stream' => $this->resolvedStream(),
            'highlight' => $this->highlightedInspection(),
        ]);
    }

    /**
     * @return array{entries:list<array<string,mixed>>,next_cursor:?string,has_more:bool}
     */
    public function resolvedStream(): array
    {
        $search = app(AuditQuery::class)
            ->search($this->criteria())
            ->limit(self::PAGE_SIZE);

        if (is_string($this->after) && trim($this->after) !== '') {
            $search = $search->after($this->after);
        }

        $entries = $search->get();
        $normalizer = app(InspectionNormalizer::class);
        $sagaRecords = app(SagaInspectionQuery::class)->forAuditEntries($entries->all());
        $sagasByEventId = [];

        foreach ($sagaRecords as $record) {
            $sagasByEventId[(string) $record->saga->event_id][] = [
                ...$normalizer->sagaRecord($record),
                'url' => SagaInspector::url(saga_key: (string) $record->saga->getKey()),
            ];
        }

        $rows = [];

        foreach ($entries as $entry) {
            $operationId = is_string($entry->operation_id) && $entry->operation_id !== '' ? (string) $entry->operation_id : null;
            $correlationId = is_string($entry->correlation_id) && $entry->correlation_id !== '' ? (string) $entry->correlation_id : null;

            $rows[] = [
                ...$normalizer->auditEntry($entry),
                'is_highlighted' => $this->highlightEventId === (string) $entry->event_id,
                'highlight_url' => self::url(
                    filters: $this->filters,
                    after: $this->after,
                    highlight_event_id: (string) $entry->event_id,
                ),
                'correlation_url' => $correlationId === null
                    ? null
                    : CorrelationTreeViewer::url(
                        correlation_id: $correlationId,
                        event_id: (string) $entry->event_id,
                ),
                'operation_url' => $operationId === null ? null : $this->operationUrl($operationId),
                'sagas' => $sagasByEventId[(string) $entry->event_id] ?? [],
            ];
        }

        return [
            'entries' => $rows,
            'next_cursor' => $search->nextCursor(),
            'has_more' => $search->nextCursor() !== null,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function highlightedInspection(): ?array
    {
        if (! is_string($this->highlightEventId) || trim($this->highlightEventId) === '') {
            return null;
        }

        $normalizer = app(InspectionNormalizer::class);
        $audit = app(AuditQuery::class);
        $inspection = $audit->inspect($this->highlightEventId);
        $correction = $audit->inspectCorrectionChain($this->highlightEventId);

        return [
            'selected' => $normalizer->auditEntry($inspection['selected']),
            'parent' => $inspection['parent'] === null ? null : $normalizer->auditEntry($inspection['parent']),
            'parent_missing' => (bool) $inspection['parent_missing'],
            'children' => array_map(
                static fn ($entry): array => $normalizer->auditEntry($entry),
                $inspection['children'],
            ),
            'correction_anchor' => $correction['anchor'] === null ? null : $normalizer->auditEntry($correction['anchor']),
            'correction_lineage' => array_map(
                static fn (array $node): array => $normalizer->correctionLineageNode($node),
                $correction['lineage'],
            ),
        ];
    }

    private function criteria(): AuditCriteria
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->filters ?? [];

        return new AuditCriteria(
            text: $this->filterValue($filters, 'text'),
            actor: $this->actorFilter($filters),
            aggregateType: $this->filterValue($filters, 'aggregate_type'),
            aggregateId: $this->filterValue($filters, 'aggregate_id'),
            eventType: $this->filterValue($filters, 'event_type'),
            recordedFrom: $this->dateValue($filters, 'recorded_from', '00:00:00.000000'),
            recordedUntil: $this->dateValue($filters, 'recorded_until', '23:59:59.999999'),
            releaseId: $this->filterValue($filters, 'release_id'),
            operationId: $this->filterValue($filters, 'operation_id'),
            correlationId: $this->filterValue($filters, 'correlation_id'),
            isCorrection: $this->booleanValue($filters, 'is_correction'),
            isLegacyImported: $this->booleanValue($filters, 'is_legacy_imported'),
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function actorFilter(array $filters): ?AuditActorFilter
    {
        $value = $this->filterValue($filters, 'actor');

        if ($value === null) {
            return null;
        }

        return strtolower($value) === 'system'
            ? AuditActorFilter::system()
            : AuditActorFilter::match(value: $value);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filterValue(array $filters, string $key): ?string
    {
        $value = $filters[$key] ?? null;

        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function dateValue(array $filters, string $key, string $time): ?DateTimeImmutable
    {
        $value = $this->filterValue($filters, $key);

        return $value === null
            ? null
            : new DateTimeImmutable(sprintf('%s %s', $value, $time), new DateTimeZone('UTC'));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function booleanValue(array $filters, string $key): ?bool
    {
        return match ($filters[$key] ?? null) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };
    }

    private function operationUrl(string $operationId): string
    {
        try {
            return OperationResource::getUrl('index', ['tableSearch' => $operationId]);
        } catch (\Throwable) {
            return static::fallbackUrl('/operations', ['tableSearch' => $operationId]);
        }
    }
}
