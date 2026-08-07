<?php

declare(strict_types=1);

use Filament\Panel;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Filament\Audit\AuditLogPage;
use Init\Photon\Filament\Audit\PerActorView;
use Init\Photon\Filament\Audit\PerCorrelationTreeView;
use Init\Photon\Filament\RootPlugin;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\Audit\AuditQuery;

uses(RefreshDatabase::class);

function bindAuditAuthorizer(bool $allowed): void
{
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowed) implements PhotonAuthorizer
    {
        public function __construct(private readonly bool $allowed) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return $this->allowed && $documentKey === 'audits';
        }
    });
}

function insertAuditPageEvent(array $overrides = []): string
{
    $eventId = $overrides['event_id'] ?? sprintf(
        '10000000-0000-7000-8000-%012d',
        (int) ($overrides['append_order'] ?? 1),
    );

    DB::table('photon_events')->insert([
        'event_id' => $eventId,
        'append_order' => $overrides['append_order'] ?? 1,
        'aggregate_type' => $overrides['aggregate_type'] ?? 'profile',
        'aggregate_id' => $overrides['aggregate_id'] ?? 'aggregate-1',
        'aggregate_version' => $overrides['aggregate_version'] ?? 1,
        'event_type' => $overrides['event_type'] ?? 'ExampleEvent',
        'schema_version' => 1,
        'payload' => json_encode(['ok' => true], JSON_THROW_ON_ERROR),
        'metadata' => json_encode(array_merge([
            'parent_event_id' => null,
            'correlation_id' => null,
            'is_correction' => false,
            'is_internal' => false,
            'legacy_source' => null,
            'imported_at' => null,
            'original_record_id' => null,
            'is_legacy' => false,
            'corrects_event_id' => null,
            'restored_from' => null,
            'command_id' => null,
            'causation_id' => null,
            'actor' => 'System',
            'inverse_events' => [],
        ], $overrides['metadata'] ?? []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => null,
        'release_id' => $overrides['release_id'] ?? null,
        'operation_id' => $overrides['operation_id'] ?? null,
        'correlation_id' => $overrides['correlation_id'] ?? null,
        'effective_at' => $overrides['effective_at'] ?? '2026-05-15 00:00:00.000000',
        'recorded_at' => $overrides['recorded_at'] ?? '2026-05-15 00:00:00.000000',
        'bumps_aggregate_version' => $overrides['bumps_aggregate_version'] ?? true,
    ]);

    return $eventId;
}

/**
 * @param  array<string, mixed>  $filters
 */
function criteriaFromPageFilters(array $filters): AuditCriteria
{
    $page = app(AuditLogPage::class);
    $page->tableFilters = $filters;

    $method = new ReflectionMethod($page, 'criteria');
    $method->setAccessible(true);

    /** @var AuditCriteria $criteria */
    $criteria = $method->invoke($page);

    return $criteria;
}

it('registers the audit page through the shared Photon plugin and fails closed on unauthorized access', function (): void {
    bindAuditAuthorizer(false);

    $panel = Panel::make()
        ->id('admin')
        ->default();

    RootPlugin::make()->register($panel);

    expect($panel->getPages())->toContain(AuditLogPage::class)
        ->and($panel->getPages())->toContain(PerActorView::class)
        ->and($panel->getPages())->toContain(PerCorrelationTreeView::class)
        ->and(AuditLogPage::canAccess())->toBeFalse()
        ->and(AuditLogPage::shouldRegisterNavigation())->toBeFalse();
});

it('maps filament filter state into audit criteria and reuses AuditQuery for the resulting rows', function (): void {
    bindAuditAuthorizer(true);

    insertAuditPageEvent([
        'append_order' => 21,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-21',
        'event_type' => 'ProfileSaved',
        'release_id' => 'release-21',
        'operation_id' => 'operation-21',
        'correlation_id' => 'correlation-21',
        'recorded_at' => '2026-05-10 09:00:00.000000',
        'metadata' => [
            'actor' => '{"type":"Admin","id":"user-21","label":"Alice Example"}',
        ],
    ]);

    insertAuditPageEvent([
        'append_order' => 22,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-legacy-22',
        'event_type' => 'ProfileAuditImported',
        'release_id' => 'release-22',
        'operation_id' => 'operation-22',
        'correlation_id' => 'correlation-22',
        'recorded_at' => '2026-05-11 09:00:00.000000',
        'metadata' => [
            'actor' => 'migration:profile-audits',
            'is_legacy' => true,
        ],
        'bumps_aggregate_version' => false,
    ]);

    $criteria = criteriaFromPageFilters([
        'text' => ['value' => 'profile'],
        'actor' => ['value' => 'profile-audits'],
        'aggregate' => [
            'aggregate_type' => 'profile',
            'aggregate_id' => 'profile-legacy-22',
        ],
        'event_type' => ['value' => 'ProfileAuditImported'],
        'recorded_at' => [
            'from' => '2026-05-11',
            'until' => '2026-05-11',
        ],
        'release_id' => ['value' => 'release-22'],
        'operation_id' => ['value' => 'operation-22'],
        'correlation_id' => ['value' => 'correlation-22'],
        'is_legacy_imported' => ['value' => '1'],
    ]);

    $rows = app(AuditQuery::class)
        ->search($criteria)
        ->get();

    expect($criteria->text)->toBe('profile')
        ->and($criteria->actor?->value)->toBe('profile-audits')
        ->and($criteria->aggregateType)->toBe('profile')
        ->and($criteria->aggregateId)->toBe('profile-legacy-22')
        ->and($criteria->eventType)->toBe('ProfileAuditImported')
        ->and($criteria->recordedFrom)->toEqual(new DateTimeImmutable('2026-05-11 00:00:00.000000', new DateTimeZone('UTC')))
        ->and($criteria->recordedUntil)->toEqual(new DateTimeImmutable('2026-05-11 23:59:59.999999', new DateTimeZone('UTC')))
        ->and($criteria->releaseId)->toBe('release-22')
        ->and($criteria->operationId)->toBe('operation-22')
        ->and($criteria->correlationId)->toBe('correlation-22')
        ->and($criteria->isLegacyImported)->toBeTrue()
        ->and($rows)->toHaveCount(1)
        ->and($rows->first()?->append_order)->toBe(22)
        ->and($rows->first()?->actor_display)->toBe('migration:profile-audits');
});

it('renders the chain inspector slide-over from the shared inspection payload and relabels aggregate parentage', function (): void {
    bindAuditAuthorizer(true);

    $rootId = insertAuditPageEvent([
        'append_order' => 31,
        'event_id' => 'audit-root-31',
        'event_type' => 'ProfileCreated',
        'correlation_id' => 'correlation-31',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-31-A',
            'causation_id' => null,
        ],
    ]);
    $childId = insertAuditPageEvent([
        'append_order' => 32,
        'event_id' => 'audit-child-32',
        'aggregate_id' => 'profile-chain-31',
        'aggregate_version' => 2,
        'event_type' => 'ProfilePublished',
        'correlation_id' => 'correlation-31',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-31-B',
            'causation_id' => $rootId,
        ],
    ]);

    $page = app(AuditLogPage::class);
    $table = $page->table(Table::make($page));
    $action = $table->getFlatRecordActions()['inspectChain'];
    $action->record(AuditEntry::query()->findOrFail($childId));
    $content = $action->getModalContent();
    $html = $content instanceof View ? $content->render() : (string) $content;

    expect($table->getColumns()['parent_event_id']->getLabel())->toBe('Aggregate parent')
        ->and($html)->toContain('Selected event')
        ->and($html)->toContain('ProfilePublished')
        ->and($html)->toContain('command-31-B')
        ->and($html)->toContain('Correlation tree')
        ->and($html)->toContain('Selected');
});

it('maps system actor filter text into the dedicated system actor intent', function (): void {
    bindAuditAuthorizer(true);

    $criteria = criteriaFromPageFilters([
        'actor' => ['value' => 'system'],
    ]);

    expect($criteria->actor?->isSystem())->toBeTrue();
});

it('registers shared csv and json header actions for compliance export', function (): void {
    bindAuditAuthorizer(true);

    $page = app(AuditLogPage::class);
    $table = $page->table(Table::make($page));
    $headerActionNames = array_map(
        static fn ($action): string => $action->getName(),
        $table->getHeaderActions(),
    );

    expect($headerActionNames)->toContain(
        'exportAuditCsv',
        'exportAuditJson',
        'resetAuditCriteria',
    );
});
