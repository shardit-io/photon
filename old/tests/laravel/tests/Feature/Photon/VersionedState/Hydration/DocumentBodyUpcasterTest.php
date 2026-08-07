<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotDescriptor;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepair;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepairCoordinator;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepairer;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcasterRegistry;
use Symfony\Component\Process\Process;
use Tests\Support\TestingDatabaseScope;

final class HydrationMetadataFixtureLegacyEvent extends LegacyDataImportedEvent
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}

final class HydrationMetadataFixtureEvent extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}

final class HydrationMetadataFixtureV1ToV2Upcaster implements Upcaster
{
    public function upcast(array $payload, int $fromVersion): array
    {
        return [
            'profileId' => (string) ($payload['profileId'] ?? ''),
            'displayName' => (string) ($payload['name'] ?? ''),
        ];
    }
}

beforeEach(function (): void {
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('filesystems.disks.blob-archive', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-archive'),
        'url' => 'https://example.test/blob-archive',
    ]);
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Config::set('photon.versioned_state.partitions.archive_storage.disk', 'blob-archive');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', 'cold-storage');

    Storage::fake('blob-permanent');
    Storage::fake('blob-archive');

    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);

    app(EventTypeRegistry::class)->register(HydrationMetadataFixtureEvent::class);
    app(EventTypeRegistry::class)->register(HydrationMetadataFixtureLegacyEvent::class);
});

function snapshotKeyFromUrl(string $snapshotUrl): string
{
    $needle = 'crdt-snapshots/';
    $position = strpos($snapshotUrl, $needle);

    expect($position)->not->toBeFalse();

    return substr($snapshotUrl, $position);
}

/**
 * @param  list<array<string, mixed>>  $queryLog
 * @return list<string>
 */
function latestRowAggregationQueries(array $queryLog): array
{
    return array_values(array_filter(
        array_map(
            static fn (array $entry): string => strtolower((string) ($entry['query'] ?? '')),
            $queryLog,
        ),
        static fn (string $sql): bool => str_contains($sql, 'from "photon_events"')
            && str_contains($sql, 'max(')
            && str_contains($sql, 'append_order')
            && str_contains($sql, 'group by'),
    ));
}

function seedDocumentProjection(string $documentId, string $bodyAggregateId, string $route): void
{
    $referenceId = (string) Str::uuid7();

    DB::table('photon_document_views')->insert([
        'id' => $documentId,
        'page_key' => 'page:'.trim($route, '/'),
        'route' => $route,
        'name' => 'Backfill inline history',
        'document_payload' => json_encode([
            'id' => $documentId,
            'name' => 'Backfill inline history',
            'route' => $route,
            'updatedAt' => '2026-05-19T05:00:00.000Z',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'body_ref_id' => $referenceId,
        'body_aggregate_id' => $bodyAggregateId,
        'aggregate_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('photon_references')->insert([
        'reference_id' => $referenceId,
        'source_aggregate_type' => 'document',
        'source_aggregate_id' => $documentId,
        'target_aggregate_type' => DocumentBody::TYPE,
        'target_aggregate_id' => $bodyAggregateId,
        'binding_kind' => 'live',
        'pinned_aggregate_version' => null,
        'pinned_time' => null,
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function seedInlineBodyProjection(string $bodyAggregateId, string $locale, string $eventId, string $snapshot): void
{
    $timestamp = now();

    DB::table('photon_document_body_views')->updateOrInsert(
        ['id' => $bodyAggregateId],
        [
            'locale_snapshots' => json_encode([
                strtolower($locale) => [
                    'snapshot_url' => 'inline://'.base64_encode($snapshot),
                    'size_bytes' => strlen($snapshot),
                    'checksum' => hash('sha256', $snapshot),
                    'event_id' => $eventId,
                ],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ],
    );
}

function insertStoredEventRow(array $row): void
{
    $appendOrder = ((int) DB::table(EventStore::TABLE)->max('append_order')) + 1;
    $recordedAt = now()->addMicrosecond();
    $metadata = $row['metadata'] ?? [];
    $correlationId = $row['correlation_id'] ?? (is_array($metadata) ? ($metadata['correlation_id'] ?? null) : null);

    DB::table(EventStore::TABLE)->insert([
        'event_id' => (string) ($row['event_id'] ?? Str::uuid7()),
        'append_order' => $appendOrder,
        'aggregate_type' => (string) $row['aggregate_type'],
        'aggregate_id' => (string) $row['aggregate_id'],
        'aggregate_version' => (int) ($row['aggregate_version'] ?? 1),
        'event_type' => (string) $row['event_type'],
        'schema_version' => (int) ($row['schema_version'] ?? 1),
        'payload' => json_encode($row['payload'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'parent_event_id' => $row['parent_event_id'] ?? null,
        'release_id' => $row['release_id'] ?? null,
        'operation_id' => $row['operation_id'] ?? null,
        'correlation_id' => is_string($correlationId) ? $correlationId : null,
        'effective_at' => $row['effective_at'] ?? $recordedAt,
        'recorded_at' => $row['recorded_at'] ?? $recordedAt,
        'bumps_aggregate_version' => (bool) ($row['bumps_aggregate_version'] ?? true),
    ]);
}

function insertStoredProfileEventRow(
    string $eventType,
    string $aggregateId,
    string $eventId,
    array $payload,
    array $metadata,
): void {
    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => $eventType,
        'schema_version' => 1,
        'payload' => $payload,
        'metadata' => $metadata,
        'bumps_aggregate_version' => true,
    ]);
}

function startConcurrentDocumentBodyAppendProcess(
    string $aggregateId,
    string $eventId,
    string $snapshot,
    string $locale = 'en',
): Process {
    $script = sprintf(<<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\DB::statement("SET lock_timeout TO '1s'");

$snapshot = base64_decode(%s, true);

if (! is_string($snapshot)) {
    throw new RuntimeException('Unable to decode concurrent append snapshot.');
}

$aggregateId = %s;
$eventId = %s;
$descriptor = app(Init\Photon\Pages\Crdt\YDocBlobStore::class)->persistBackfilledAggregateSnapshot($aggregateId, $eventId, $snapshot);

app(Init\Photon\VersionedState\EventStore::class)->append(
    Init\Photon\Pages\Events\DocumentBodyApplied::forLocale(
        locale: %s,
        snapshotUrl: $descriptor->snapshotUrl,
        sizeBytes: $descriptor->sizeBytes,
        checksum: $descriptor->checksum,
        eventId: $eventId,
    ),
    Init\Photon\Pages\Aggregates\DocumentBody::TYPE,
    $aggregateId,
    null,
);

echo json_encode([
    'event_id' => $eventId,
    'snapshot_url' => $descriptor->snapshotUrl,
], JSON_THROW_ON_ERROR);
PHP,
        var_export(base64_encode($snapshot), true),
        var_export($aggregateId, true),
        var_export($eventId, true),
        var_export($locale, true),
    );
    $process = new Process([PHP_BINARY, '-r', $script], base_path(), TestingDatabaseScope::subprocessEnvironment());
    $process->setTimeout(30);
    $process->start();

    return $process;
}

function seedLegacyInlineDocumentBodyEvent(
    string $aggregateId,
    string $eventId,
    string $snapshot,
    string $locale = 'en',
    ?string $correlationId = null,
    mixed $isLegacy = false,
    bool $useInlineSnapshotUrl = false,
): void {
    $payload = $useInlineSnapshotUrl
        ? [
            'snapshot_url' => 'inline://'.base64_encode($snapshot),
            'size_bytes' => strlen($snapshot),
            'checksum' => hash('sha256', $snapshot),
            'locale' => $locale,
        ]
        : [
            'yjsUpdateBlob' => $snapshot,
            'locale' => $locale,
        ];

    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 1,
        'payload' => $payload,
        'metadata' => [
            'correlation_id' => $correlationId,
            'is_legacy' => $isLegacy,
        ],
        'correlation_id' => $correlationId,
        'bumps_aggregate_version' => false,
    ]);
}

it('uses metadata is_legacy instead of PHP class shape when deciding whether to bypass upcasters', function (): void {
    $registry = app(UpcasterRegistry::class);
    $registry->register(HydrationMetadataFixtureEvent::class, 1, new HydrationMetadataFixtureV1ToV2Upcaster);
    $registry->register(HydrationMetadataFixtureLegacyEvent::class, 1, new HydrationMetadataFixtureV1ToV2Upcaster);
    $profileOne = (string) Str::uuid7();
    $profileTwo = (string) Str::uuid7();
    $legacyMarkedEventId = (string) Str::uuid7();
    $legacyClassEventId = (string) Str::uuid7();

    insertStoredProfileEventRow(
        HydrationMetadataFixtureEvent::class,
        $profileOne,
        $legacyMarkedEventId,
        ['profileId' => $profileOne, 'displayName' => 'Ada'],
        ['is_legacy' => true],
    );
    insertStoredProfileEventRow(
        HydrationMetadataFixtureLegacyEvent::class,
        $profileTwo,
        $legacyClassEventId,
        ['profileId' => $profileTwo, 'name' => 'Grace'],
        ['is_legacy' => false],
    );

    $store = app(EventStore::class);
    $legacyMarked = iterator_to_array($store->loadStream('profile', $profileOne), false)[0];
    $legacyClassButCurrentMetadata = iterator_to_array($store->loadStream('profile', $profileTwo), false)[0];

    expect($legacyMarked)->toBeInstanceOf(HydrationMetadataFixtureEvent::class)
        ->and($legacyMarked->displayName)->toBe('Ada')
        ->and($legacyMarked->metadata->isLegacy)->toBeTrue()
        ->and($legacyClassButCurrentMetadata)->toBeInstanceOf(HydrationMetadataFixtureLegacyEvent::class)
        ->and($legacyClassButCurrentMetadata->displayName)->toBe('Grace')
        ->and($legacyClassButCurrentMetadata->metadata->isLegacy)->toBeFalse();
});

it('treats malformed persisted is_legacy values as non-legacy during event-store replay', function (mixed $storedLegacyFlag): void {
    $registry = app(UpcasterRegistry::class);
    $registry->register(HydrationMetadataFixtureEvent::class, 1, new HydrationMetadataFixtureV1ToV2Upcaster);
    $profileId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();

    insertStoredProfileEventRow(
        HydrationMetadataFixtureEvent::class,
        $profileId,
        $eventId,
        ['profileId' => $profileId, 'name' => 'Ada'],
        ['is_legacy' => $storedLegacyFlag],
    );

    $event = iterator_to_array(app(EventStore::class)->loadStream('profile', $profileId), false)[0];

    expect($event)->toBeInstanceOf(HydrationMetadataFixtureEvent::class)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->metadata->isLegacy)->toBeFalse();
})->with([
    'string true' => 'true',
    'string false' => 'false',
    'int one' => 1,
    'int zero' => 0,
]);

it('treats malformed persisted is_legacy values as non-legacy in direct hydrator calls', function (mixed $storedLegacyFlag): void {
    $registry = app(UpcasterRegistry::class);
    $registry->register(HydrationMetadataFixtureEvent::class, 1, new HydrationMetadataFixtureV1ToV2Upcaster);

    $event = app(StoredEventHydrator::class)->hydrate(new StoredEventEnvelope(
        eventId: 'stored-event-legacy-flag',
        appendOrder: 7,
        aggregateType: 'profile',
        aggregateId: 'profile-7',
        aggregateVersion: 1,
        eventType: HydrationMetadataFixtureEvent::class,
        schemaVersion: 1,
        payload: ['profileId' => 'profile-7', 'name' => 'Ada'],
        metadata: [
            'is_legacy' => $storedLegacyFlag,
            'legacy_source' => 'legacy_profiles',
            'imported_at' => '2026-05-15T04:11:12.000000Z',
            'original_record_id' => '42',
        ],
        parentEventId: null,
        releaseId: null,
        operationId: null,
        correlationId: null,
        effectiveAt: new DateTimeImmutable('2026-05-15 04:11:12 UTC'),
        recordedAt: new DateTimeImmutable('2026-05-15 04:11:12 UTC'),
        bumpsAggregateVersion: false,
    ));

    expect($event)->toBeInstanceOf(HydrationMetadataFixtureEvent::class)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->metadata->isLegacy)->toBeFalse();
})->with([
    'direct string true' => 'true',
    'direct string false' => 'false',
    'direct int one' => 1,
    'direct int zero' => 0,
]);

it('treats malformed persisted is_legacy values as non-legacy in audit views and live filters', function (mixed $storedLegacyFlag): void {
    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();

    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => HydrationMetadataFixtureEvent::class,
        'schema_version' => 2,
        'payload' => [
            'profileId' => $aggregateId,
            'displayName' => 'Ada',
        ],
        'metadata' => [
            'actor' => 'System',
            'is_legacy' => $storedLegacyFlag,
        ],
        'bumps_aggregate_version' => true,
    ]);

    $nonLegacyRows = app(AuditQuery::class)
        ->search(new AuditCriteria(aggregateId: $aggregateId, isLegacyImported: false))
        ->get();
    $legacyRows = app(AuditQuery::class)
        ->search(new AuditCriteria(aggregateId: $aggregateId, isLegacyImported: true))
        ->get();

    expect($nonLegacyRows)->toHaveCount(1)
        ->and($nonLegacyRows->first()?->event_id)->toBe($eventId)
        ->and($nonLegacyRows->first()?->is_legacy_imported_flag)->toBeFalse()
        ->and($legacyRows)->toHaveCount(0);
})->with([
    'audit string true' => 'true',
    'audit string false' => 'false',
    'audit int one' => 1,
    'audit int zero' => 0,
]);

it('treats malformed persisted is_legacy values as non-legacy when matching archived audit rows', function (mixed $storedLegacyFlag): void {
    $rowSource = app(OrderedEventRowSource::class);
    $method = new ReflectionMethod($rowSource, 'rowMatches');
    $method->setAccessible(true);
    $archivedRow = [
        'event_id' => 'archived-malformed-legacy-flag',
        'append_order' => 77,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-archived-malformed',
        'aggregate_version' => 1,
        'event_type' => HydrationMetadataFixtureEvent::class,
        'schema_version' => 2,
        'payload' => ['ok' => true],
        'metadata' => [
            'actor' => 'System',
            'is_legacy' => $storedLegacyFlag,
        ],
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'recorded_at' => '2026-05-19 00:00:00.000000',
        'effective_at' => '2026-05-19 00:00:00.000000',
    ];

    expect($method->invoke($rowSource, $archivedRow, ['is_legacy' => false]))->toBeTrue()
        ->and($method->invoke($rowSource, $archivedRow, ['is_legacy' => true]))->toBeFalse();
})->with([
    'archived string true' => 'true',
    'archived string false' => 'false',
    'archived int one' => 1,
    'archived int zero' => 0,
]);

it('upcasts reference-style document body rows through both load paths and backfills locale into metadata', function (): void {
    $aggregateId = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $snapshotUrl = 'https://cdn.example.test/crdt-snapshots/page-7/event-9/snapshot.json';
    $checksum = hash('sha256', 'reference-snapshot');

    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 1,
        'payload' => [
            'snapshotUrl' => $snapshotUrl,
            'sizeBytes' => 321,
            'checksum' => $checksum,
            'locale' => 'KK',
        ],
        'metadata' => [
            'correlation_id' => $correlationId,
            'is_legacy' => false,
        ],
        'correlation_id' => $correlationId,
        'bumps_aggregate_version' => false,
    ]);

    $store = app(EventStore::class);
    $fromStream = iterator_to_array($store->loadStream(DocumentBody::TYPE, $aggregateId), false)[0];
    $fromCorrelation = iterator_to_array($store->loadByCorrelation($correlationId), false)[0];

    expect($fromStream)->toBeInstanceOf(DocumentBodyApplied::class)
        ->and($fromStream->snapshot_url)->toBe($snapshotUrl)
        ->and($fromStream->size_bytes)->toBe(321)
        ->and($fromStream->locale())->toBe('kk')
        ->and($fromCorrelation)->toBeInstanceOf(DocumentBodyApplied::class)
        ->and($fromCorrelation->snapshot_url)->toBe($fromStream->snapshot_url)
        ->and($fromCorrelation->metadata->bodyLocale)->toBe('kk');
});

it('fails closed for inline legacy document body rows until they are remediated explicitly', function (): void {
    $documentId = (string) Str::uuid7();
    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $route = '/legacy-inline-body';
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Legacy inline body'],
    ]]);

    seedDocumentProjection($documentId, $aggregateId, $route);

    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 1,
        'payload' => [
            'yjsUpdateBlob' => $snapshot,
            'locale' => 'en',
        ],
        'metadata' => [
            'is_legacy' => false,
        ],
        'bumps_aggregate_version' => false,
    ]);
    seedInlineBodyProjection($aggregateId, 'en', $eventId, $snapshot);

    $store = app(EventStore::class);
    expect(fn () => iterator_to_array($store->loadStream(DocumentBody::TYPE, $aggregateId), false))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
    expect(fn () => app(EventSourcedStaticPageRepository::class)->findByPath($route, 'en'))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
});

it('fails closed for document body legacy metadata rows with inline payloads through both event store load paths', function (): void {
    $snapshotUrlAggregateId = (string) Str::uuid7();
    $snapshotUrlEventId = (string) Str::uuid7();
    $snapshotUrlCorrelationId = (string) Str::uuid7();
    $snapshotUrlSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero-inline-url',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Legacy inline snapshot url'],
    ]]);
    $legacyBlobAggregateId = (string) Str::uuid7();
    $legacyBlobEventId = (string) Str::uuid7();
    $legacyBlobCorrelationId = (string) Str::uuid7();
    $legacyBlobSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero-legacy-blob',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Legacy inline blob'],
    ]]);

    seedLegacyInlineDocumentBodyEvent(
        $snapshotUrlAggregateId,
        $snapshotUrlEventId,
        $snapshotUrlSnapshot,
        correlationId: $snapshotUrlCorrelationId,
        isLegacy: true,
        useInlineSnapshotUrl: true,
    );
    seedLegacyInlineDocumentBodyEvent(
        $legacyBlobAggregateId,
        $legacyBlobEventId,
        $legacyBlobSnapshot,
        correlationId: $legacyBlobCorrelationId,
        isLegacy: true,
        useInlineSnapshotUrl: false,
    );

    expect(fn () => iterator_to_array(app(EventStore::class)->loadStream(DocumentBody::TYPE, $snapshotUrlAggregateId), false))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
    expect(fn () => iterator_to_array(app(EventStore::class)->loadByCorrelation($snapshotUrlCorrelationId), false))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
    expect(fn () => iterator_to_array(app(EventStore::class)->loadStream(DocumentBody::TYPE, $legacyBlobAggregateId), false))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
    expect(fn () => iterator_to_array(app(EventStore::class)->loadByCorrelation($legacyBlobCorrelationId), false))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');
});

it('backfills inline document body rows in place, syncs projections, writes streamed reports, and unblocks normal replay', function (): void {
    $repository = app(EventSourcedStaticPageRepository::class);
    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $route = '/backfill-inline-history';
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Recovered from inline history'],
    ]]);

    seedDocumentProjection($documentId, $bodyAggregateId, $route);
    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $bodyAggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 1,
        'payload' => [
            'yjsUpdateBlob' => $snapshot,
            'locale' => 'EN',
        ],
        'metadata' => [
            'correlation_id' => $correlationId,
            'is_legacy' => false,
        ],
        'correlation_id' => $correlationId,
        'bumps_aggregate_version' => false,
    ]);
    seedInlineBodyProjection($bodyAggregateId, 'en', $eventId, $snapshot);

    expect(fn () => $repository->findByPath($route, 'en'))
        ->toThrow(RuntimeException::class, 'photon:document-body:backfill-blob-references');

    $dryRunExit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 1,
        '--dry-run' => true,
        '--json' => true,
    ]);
    $dryRunPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rowBeforeRewrite = DB::table(EventStore::TABLE)
        ->where('event_id', $eventId)
        ->firstOrFail(['payload', 'metadata']);

    expect($dryRunExit)->toBe(0)
        ->and($dryRunPayload['summary']['would_backfill'])->toBe(1)
        ->and(Storage::disk('blob-permanent')->allFiles())->toBe([]);

    $writeExit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $writePayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rowAfterRewrite = DB::table(EventStore::TABLE)
        ->where('event_id', $eventId)
        ->firstOrFail(['payload', 'metadata']);
    $rewrittenPayload = json_decode((string) $rowAfterRewrite->payload, true, flags: JSON_THROW_ON_ERROR);
    $rewrittenMetadata = json_decode((string) $rowAfterRewrite->metadata, true, flags: JSON_THROW_ON_ERROR);
    $reportPath = (string) $writePayload['report_path'];
    $reportRowsPath = (string) ($writePayload['report_rows_path'] ?? '');
    $backfilledSnapshotUrl = (string) ($rewrittenPayload['snapshot_url'] ?? '');
    $projectionSnapshot = DB::table('photon_document_body_views')
        ->where('id', $bodyAggregateId)
        ->value('locale_snapshots');
    $decodedProjectionSnapshots = json_decode((string) $projectionSnapshot, true, flags: JSON_THROW_ON_ERROR);

    expect($rowBeforeRewrite->payload)->not->toBe($rowAfterRewrite->payload)
        ->and($writeExit)->toBe(0)
        ->and($writePayload['summary']['backfilled'])->toBe(1)
        ->and($backfilledSnapshotUrl)->not->toBe('')
        ->and($backfilledSnapshotUrl)->not->toStartWith('inline://')
        ->and($rewrittenMetadata['body_locale'] ?? null)->toBe('en')
        ->and($rewrittenMetadata['document_body_blob_backfill']['source'] ?? null)->toBe('yjs_update_blob')
        ->and(file_exists($reportPath))->toBeTrue()
        ->and(file_exists($reportRowsPath))->toBeTrue()
        ->and($decodedProjectionSnapshots['en']['snapshot_url'] ?? null)->toBe($backfilledSnapshotUrl)
        ->and(Storage::disk('blob-permanent')->exists(snapshotKeyFromUrl($backfilledSnapshotUrl)))->toBeTrue();

    $repeatExit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $repeatPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($repeatExit)->toBe(0)
        ->and($repeatPayload['summary']['backfilled'])->toBe(0)
        ->and($repeatPayload['summary']['inspected'])->toBe(0);

    $store = app(EventStore::class);
    $fromStream = iterator_to_array($store->loadStream(DocumentBody::TYPE, $bodyAggregateId), false)[0];
    $fromCorrelation = iterator_to_array($store->loadByCorrelation($correlationId), false)[0];
    $resolvedDocument = $repository->findByPath($route, 'en');

    expect($fromStream)->toBeInstanceOf(DocumentBodyApplied::class)
        ->and($fromStream->locale())->toBe('en')
        ->and($fromStream->snapshot_url)->toBe($backfilledSnapshotUrl)
        ->and($fromCorrelation)->toBeInstanceOf(DocumentBodyApplied::class)
        ->and($fromCorrelation->snapshot_url)->toBe($backfilledSnapshotUrl)
        ->and($resolvedDocument?->blocks[0]->props['title'] ?? null)->toBe('Recovered from inline history');
});

it('keeps the rewritten row retryable when projection repair fails once', function (): void {
    $repository = app(EventSourcedStaticPageRepository::class);
    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $route = '/backfill-retry-after-repair-failure';
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Recovered after retry'],
    ]]);
    $shouldThrow = true;

    app(ProjectorRegistry::class)->register(new class(function () use (&$shouldThrow): bool {
        if (! $shouldThrow) {
            return false;
        }

        $shouldThrow = false;

        return true;
    }) extends Projector
    {
        /**
         * @param  Closure(): bool  $shouldThrow
         */
        public function __construct(private readonly Closure $shouldThrow) {}

        public function applyDocumentBodyApplied(DocumentBodyApplied $event): void
        {
            if (($this->shouldThrow)()) {
                throw new RuntimeException('Simulated projection repair failure.');
            }
        }
    });

    seedDocumentProjection($documentId, $bodyAggregateId, $route);
    insertStoredEventRow([
        'event_id' => $eventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $bodyAggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 1,
        'payload' => [
            'yjsUpdateBlob' => $snapshot,
            'locale' => 'EN',
        ],
        'metadata' => [
            'correlation_id' => $correlationId,
            'is_legacy' => false,
        ],
        'correlation_id' => $correlationId,
        'bumps_aggregate_version' => false,
    ]);
    seedInlineBodyProjection($bodyAggregateId, 'en', $eventId, $snapshot);

    $firstExit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $firstPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rowAfterFailure = DB::table(EventStore::TABLE)
        ->where('event_id', $eventId)
        ->firstOrFail(['payload', 'metadata']);
    $failedPayload = json_decode((string) $rowAfterFailure->payload, true, flags: JSON_THROW_ON_ERROR);
    $failedMetadata = json_decode((string) $rowAfterFailure->metadata, true, flags: JSON_THROW_ON_ERROR);
    $failedReportRows = array_map(
        static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        file((string) $firstPayload['report_rows_path'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    );

    expect($firstExit)->toBe(1)
        ->and($firstPayload['summary']['inspected'])->toBe(1)
        ->and($firstPayload['summary']['backfilled'])->toBe(0)
        ->and($firstPayload['summary']['failed'])->toBe(1)
        ->and($failedPayload['yjsUpdateBlob'] ?? null)->toBe($snapshot)
        ->and($failedMetadata['document_body_blob_backfill'] ?? null)->toBeNull()
        ->and(Storage::disk('blob-permanent')->allFiles())->toBe([])
        ->and($failedReportRows)->toHaveCount(1)
        ->and($failedReportRows[0]['status'] ?? null)->toBe('failed')
        ->and((string) ($failedReportRows[0]['reason'] ?? ''))->toContain('Projection repair failed');

    $secondExit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $secondPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rowAfterRecovery = DB::table(EventStore::TABLE)
        ->where('event_id', $eventId)
        ->firstOrFail(['payload', 'metadata']);
    $recoveredPayload = json_decode((string) $rowAfterRecovery->payload, true, flags: JSON_THROW_ON_ERROR);
    $resolvedDocument = $repository->findByPath($route, 'en');

    expect($secondExit)->toBe(0)
        ->and($secondPayload['summary']['inspected'])->toBe(1)
        ->and($secondPayload['summary']['backfilled'])->toBe(1)
        ->and(($recoveredPayload['snapshot_url'] ?? ''))->not->toStartWith('inline://')
        ->and($resolvedDocument?->blocks[0]->props['title'] ?? null)->toBe('Recovered after retry');
});

it('backfills multiple chunks and repairs only the final visible snapshot per aggregate locale', function (): void {
    $repository = app(EventSourcedStaticPageRepository::class);
    $firstDocumentId = (string) Str::uuid7();
    $firstBodyAggregateId = (string) Str::uuid7();
    $secondDocumentId = (string) Str::uuid7();
    $secondBodyAggregateId = (string) Str::uuid7();
    $firstRoute = '/backfill-multi-first';
    $secondRoute = '/backfill-multi-second';
    $firstEventIds = [];
    $secondEventIds = [];

    seedDocumentProjection($firstDocumentId, $firstBodyAggregateId, $firstRoute);
    seedDocumentProjection($secondDocumentId, $secondBodyAggregateId, $secondRoute);

    foreach (['First v1', 'First v2', 'First v3'] as $title) {
        $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
            'id' => Str::slug($title),
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => $title],
        ]]);
        $eventId = (string) Str::uuid7();
        $firstEventIds[] = $eventId;
        seedLegacyInlineDocumentBodyEvent(
            $firstBodyAggregateId,
            $eventId,
            $snapshot,
            correlationId: (string) Str::uuid7(),
            isLegacy: false,
            useInlineSnapshotUrl: false,
        );
    }

    foreach (['Second v1', 'Second v2'] as $title) {
        $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
            'id' => Str::slug($title),
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => $title],
        ]]);
        $eventId = (string) Str::uuid7();
        $secondEventIds[] = $eventId;
        seedLegacyInlineDocumentBodyEvent(
            $secondBodyAggregateId,
            $eventId,
            $snapshot,
            correlationId: (string) Str::uuid7(),
            isLegacy: false,
            useInlineSnapshotUrl: false,
        );
    }

    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();

    $exit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--chunk' => 2,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queryLog = DB::connection()->getQueryLog();
    DB::connection()->disableQueryLog();

    $firstSnapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $firstBodyAggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);
    $secondSnapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $secondBodyAggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);
    $firstReportLines = file((string) $payload['report_rows_path'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $bodyProjectionQueries = array_values(array_filter(
        array_map(
            static fn (array $entry): string => (string) ($entry['query'] ?? ''),
            $queryLog,
        ),
        static fn (string $sql): bool => str_contains($sql, 'photon_document_body_views'),
    ));

    expect($exit)->toBe(0)
        ->and($payload['summary']['inspected'])->toBe(5)
        ->and($payload['summary']['backfilled'])->toBe(5)
        ->and($firstSnapshots['en']['event_id'] ?? null)->toBe($firstEventIds[2])
        ->and($secondSnapshots['en']['event_id'] ?? null)->toBe($secondEventIds[1])
        ->and($repository->findByPath($firstRoute, 'en')?->blocks[0]->props['title'] ?? null)->toBe('First v3')
        ->and($repository->findByPath($secondRoute, 'en')?->blocks[0]->props['title'] ?? null)->toBe('Second v2')
        ->and($firstReportLines)->toHaveCount(5)
        ->and(count($bodyProjectionQueries))->toBeLessThan(10);
});

it('aggregates latest document body history only once for one aggregate locale across multiple backfill chunks', function (): void {
    $repository = app(EventSourcedStaticPageRepository::class);
    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $route = '/backfill-cached-latest-row-lookup';
    $eventIds = [];

    seedDocumentProjection($documentId, $bodyAggregateId, $route);

    foreach (['Cached v1', 'Cached v2', 'Cached v3', 'Cached v4', 'Cached v5'] as $title) {
        $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
            'id' => Str::slug($title),
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => $title],
        ]]);
        $eventId = (string) Str::uuid7();
        $eventIds[] = $eventId;

        seedLegacyInlineDocumentBodyEvent(
            $bodyAggregateId,
            $eventId,
            $snapshot,
            correlationId: (string) Str::uuid7(),
            isLegacy: false,
            useInlineSnapshotUrl: false,
        );
    }

    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();

    $exit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $bodyAggregateId,
        '--chunk' => 2,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queryLog = DB::connection()->getQueryLog();
    DB::connection()->disableQueryLog();

    $snapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $bodyAggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);
    $latestLookupQueries = latestRowAggregationQueries($queryLog);

    expect($exit)->toBe(0)
        ->and($payload['summary']['inspected'])->toBe(5)
        ->and($payload['summary']['backfilled'])->toBe(5)
        ->and($snapshots['en']['event_id'] ?? null)->toBe($eventIds[4])
        ->and($repository->findByPath($route, 'en')?->blocks[0]->props['title'] ?? null)->toBe('Cached v5')
        ->and($latestLookupQueries)->toHaveCount(1);
});

it('backfilling an older inline row does not overwrite a newer reference snapshot for the same aggregate locale', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $repository = app(EventSourcedStaticPageRepository::class);
    $documentId = (string) Str::uuid7();
    $aggregateId = (string) Str::uuid7();
    $route = '/backfill-mixed-history';
    $oldEventId = (string) Str::uuid7();
    $newEventId = (string) Str::uuid7();
    $oldSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'legacy-inline',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Old inline'],
    ]]);
    $newSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'new-reference',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'New reference'],
    ]]);

    seedDocumentProjection($documentId, $aggregateId, $route);
    seedLegacyInlineDocumentBodyEvent(
        $aggregateId,
        $oldEventId,
        $oldSnapshot,
        correlationId: (string) Str::uuid7(),
        isLegacy: false,
        useInlineSnapshotUrl: false,
    );

    $newDescriptor = $blobStore->persistBackfilledAggregateSnapshot($aggregateId, $newEventId, $newSnapshot);

    insertStoredEventRow([
        'event_id' => $newEventId,
        'aggregate_type' => DocumentBody::TYPE,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => DocumentBodyApplied::class,
        'schema_version' => 2,
        'payload' => [
            'snapshot_url' => $newDescriptor->snapshotUrl,
            'size_bytes' => $newDescriptor->sizeBytes,
            'checksum' => $newDescriptor->checksum,
        ],
        'metadata' => [
            'body_locale' => 'en',
            'is_legacy' => false,
        ],
        'bumps_aggregate_version' => false,
    ]);

    DB::table('photon_document_body_views')->updateOrInsert(
        ['id' => $aggregateId],
        [
            'locale_snapshots' => json_encode([
                'en' => [
                    'snapshot_url' => $newDescriptor->snapshotUrl,
                    'size_bytes' => $newDescriptor->sizeBytes,
                    'checksum' => $newDescriptor->checksum,
                    'event_id' => $newEventId,
                ],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    );

    $store = app(EventStore::class);
    expect($repository->findByPath($route, 'en')?->blocks[0]->props['title'] ?? null)
        ->toBe('New reference');

    $exit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $aggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $snapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $aggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['summary']['inspected'])->toBe(1)
        ->and($payload['summary']['backfilled'])->toBe(1)
        ->and($snapshots['en']['event_id'] ?? null)->toBe($newEventId)
        ->and($repository->findByPath($route, 'en')?->blocks[0]->props['title'] ?? null)->toBe('New reference');
});

it('treats malformed persisted is_legacy values as non-legacy during backfill projection repair', function (mixed $storedLegacyFlag): void {
    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'legacy-inline',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Malformed legacy flag'],
    ]]);
    $captured = new class
    {
        public ?DocumentBodyBackfillProjectionRepair $repair = null;
    };

    seedLegacyInlineDocumentBodyEvent(
        $aggregateId,
        $eventId,
        $snapshot,
        correlationId: (string) Str::uuid7(),
        isLegacy: $storedLegacyFlag,
        useInlineSnapshotUrl: false,
    );

    app()->bind(DocumentBodyBackfillProjectionRepairCoordinator::class, function () use ($captured) {
        return new class($captured) implements DocumentBodyBackfillProjectionRepairCoordinator
        {
            public function __construct(private readonly object $captured) {}

            public function repairIfStillCurrent(DocumentBodyBackfillProjectionRepair $repair, int $appendOrder): bool
            {
                $this->captured->repair = $repair;

                return true;
            }
        };
    });

    $exit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $aggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['summary']['inspected'])->toBe(1)
        ->and($payload['summary']['backfilled'])->toBe(1)
        ->and($captured->repair)->toBeInstanceOf(DocumentBodyBackfillProjectionRepair::class)
        ->and($captured->repair?->isLegacy)->toBeFalse();
})->with([
    'repair string true' => 'true',
    'repair string false' => 'false',
    'repair int one' => 1,
    'repair int zero' => 0,
]);

it('serializes backfill projection repair with a concurrent live append for the same aggregate', function (): void {
    $repository = app(EventSourcedStaticPageRepository::class);
    $documentId = (string) Str::uuid7();
    $aggregateId = (string) Str::uuid7();
    $route = '/backfill-race-after-latest-check';
    $oldEventId = (string) Str::uuid7();
    $newEventId = (string) Str::uuid7();
    $oldSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'legacy-inline',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Old inline'],
    ]]);
    $newSnapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'live-reference',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'New live content'],
    ]]);
    $appendProcessState = new class
    {
        public ?Process $process = null;
    };

    seedDocumentProjection($documentId, $aggregateId, $route);
    seedLegacyInlineDocumentBodyEvent(
        $aggregateId,
        $oldEventId,
        $oldSnapshot,
        correlationId: (string) Str::uuid7(),
        isLegacy: false,
        useInlineSnapshotUrl: false,
    );
    seedInlineBodyProjection($aggregateId, 'en', $oldEventId, $oldSnapshot);

    app()->bind(DocumentBodyBackfillProjectionRepairCoordinator::class, function ($app) use (
        $aggregateId,
        $newEventId,
        $newSnapshot,
        $appendProcessState,
    ) {
        return new class($app->make(EventStore::class), $app->make(DocumentBodyBackfillProjectionRepairer::class), $aggregateId, $newEventId, $newSnapshot, $appendProcessState) implements DocumentBodyBackfillProjectionRepairCoordinator
        {
            public function __construct(
                private readonly EventStore $events,
                private readonly DocumentBodyBackfillProjectionRepairer $repairer,
                private readonly string $targetAggregateId,
                private readonly string $newEventId,
                private readonly string $newSnapshot,
                private readonly object $appendProcessState,
            ) {}

            public function repairIfStillCurrent(DocumentBodyBackfillProjectionRepair $repair, int $appendOrder): bool
            {
                $this->events->lockAndReadVersion(DocumentBody::TYPE, $repair->aggregateId);

                DB::table('photon_document_body_views')
                    ->where('id', $repair->aggregateId)
                    ->lockForUpdate()
                    ->get(['id']);

                $latestAppendOrder = DB::table(EventStore::TABLE)
                    ->where(EventStore::TABLE.'.aggregate_type', DocumentBody::TYPE)
                    ->where(EventStore::TABLE.'.event_type', DocumentBodyApplied::class)
                    ->where(EventStore::TABLE.'.aggregate_id', $repair->aggregateId)
                    ->whereRaw("{$this->localeSqlExpression()} = ?", [$repair->locale])
                    ->orderByDesc(EventStore::TABLE.'.append_order')
                    ->lockForUpdate()
                    ->value(EventStore::TABLE.'.append_order');

                if ((int) $latestAppendOrder !== $appendOrder) {
                    return false;
                }

                if ($repair->aggregateId === $this->targetAggregateId && $this->appendProcessState->process === null) {
                    $this->appendProcessState->process = startConcurrentDocumentBodyAppendProcess(
                        $repair->aggregateId,
                        $this->newEventId,
                        $this->newSnapshot,
                        $repair->locale,
                    );

                    usleep(250_000);

                    if (! $this->appendProcessState->process->isRunning()) {
                        throw new RuntimeException('Concurrent append process exited before the repair lock could serialize it.');
                    }
                }

                $this->repairer->repair($repair);

                return true;
            }

            private function localeSqlExpression(): string
            {
                return "lower(coalesce(nullif(metadata->>'body_locale', ''), nullif(payload->>'locale', ''), 'en'))";
            }
        };
    });

    $exit = Artisan::call('photon:document-body:backfill-blob-references', [
        '--aggregate-id' => $aggregateId,
        '--chunk' => 1,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rewrittenRow = DB::table(EventStore::TABLE)
        ->where('event_id', $oldEventId)
        ->firstOrFail(['payload', 'metadata']);
    $rewrittenPayload = json_decode((string) $rewrittenRow->payload, true, flags: JSON_THROW_ON_ERROR);
    $rewrittenMetadata = json_decode((string) $rewrittenRow->metadata, true, flags: JSON_THROW_ON_ERROR);
    $snapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $aggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);
    $appendProcess = $appendProcessState->process;

    expect($appendProcess)->not->toBeNull();

    $appendProcess->wait();
    $appendProcessOutput = $appendProcess->getOutput().$appendProcess->getErrorOutput();

    expect($appendProcess->isSuccessful())->toBeFalse();
    expect($appendProcessOutput)->toContain('lock timeout')
        ->and($appendProcessOutput)->toContain('pg_advisory_xact_lock');

    $descriptor = app(YDocBlobStore::class)->persistBackfilledAggregateSnapshot($aggregateId, $newEventId, $newSnapshot);

    app(EventStore::class)->append(
        DocumentBodyApplied::forLocale(
            locale: 'en',
            snapshotUrl: $descriptor->snapshotUrl,
            sizeBytes: $descriptor->sizeBytes,
            checksum: $descriptor->checksum,
            eventId: $newEventId,
        ),
        DocumentBody::TYPE,
        $aggregateId,
        null,
    );

    $newEventRow = DB::table(EventStore::TABLE)
        ->where('event_id', $newEventId)
        ->firstOrFail(['aggregate_version', 'recorded_at']);

    app(DocumentBodyBackfillProjectionRepairer::class)->repair(new DocumentBodyBackfillProjectionRepair(
        aggregateId: $aggregateId,
        aggregateVersion: (int) $newEventRow->aggregate_version,
        locale: 'en',
        eventId: $newEventId,
        snapshotUrl: $descriptor->snapshotUrl,
        sizeBytes: $descriptor->sizeBytes,
        checksum: $descriptor->checksum,
        recordedAt: new DateTimeImmutable((string) $newEventRow->recorded_at),
        correlationId: null,
        isLegacy: false,
    ));

    $snapshots = json_decode((string) DB::table('photon_document_body_views')
        ->where('id', $aggregateId)
        ->value('locale_snapshots'), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['summary']['inspected'])->toBe(1)
        ->and($payload['summary']['backfilled'])->toBe(1)
        ->and(($rewrittenPayload['snapshot_url'] ?? ''))->not->toStartWith('inline://')
        ->and($rewrittenMetadata['document_body_blob_backfill']['snapshot_url'] ?? null)->toBe($rewrittenPayload['snapshot_url'] ?? null)
        ->and($snapshots['en']['event_id'] ?? null)->toBe($newEventId)
        ->and($snapshots['en']['snapshot_url'] ?? null)->toBe($descriptor->snapshotUrl)
        ->and($repository->findByPath($route, 'en')?->blocks[0]->props['title'] ?? null)->toBe('New live content');
});

it('retains superseded permanent blobs when archive storage is unavailable instead of deleting them', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Archive safety'],
    ]]);
    $descriptor = $blobStore->persistBackfilledSnapshot('archive-doc', 'archive-event', $snapshot);
    $permanentKey = snapshotKeyFromUrl($descriptor->snapshotUrl);

    Config::set('photon.versioned_state.partitions.archive_storage.disk', '');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', '');

    $unconfigured = $blobStore->archiveSupersededSnapshot('archive-doc', 'en', $descriptor);

    expect($unconfigured->status)->toBe('retained_unconfigured')
        ->and(Storage::disk('blob-permanent')->exists($permanentKey))->toBeTrue();

    Config::set('photon.versioned_state.partitions.archive_storage.disk', 'missing-archive-disk');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', 'cold-storage');

    $failed = $blobStore->archiveSupersededSnapshot('archive-doc', 'en', $descriptor);

    expect($failed->status)->toBe('retained_failed')
        ->and(Storage::disk('blob-permanent')->exists($permanentKey))->toBeTrue();
});

it('archives superseded permanent blobs before deleting the hot copy', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Archive success'],
    ]]);
    $descriptor = $blobStore->persistBackfilledSnapshot('archive-success-doc', 'archive-success-event', $snapshot);
    $permanentKey = snapshotKeyFromUrl($descriptor->snapshotUrl);
    $archivePath = 'cold-storage/crdt-snapshots/archive-success-doc/en/archive-success-event.json';

    $result = $blobStore->archiveSupersededSnapshot('archive-success-doc', 'en', $descriptor);
    $archivePayload = json_decode(
        (string) Storage::disk('blob-archive')->get($archivePath),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    expect($result->status)->toBe('archived')
        ->and(Storage::disk('blob-archive')->exists($archivePath))->toBeTrue()
        ->and(Storage::disk('blob-permanent')->exists($permanentKey))->toBeFalse()
        ->and($archivePayload['snapshot_url'] ?? null)->toBe($descriptor->snapshotUrl)
        ->and($archivePayload['size_bytes'] ?? null)->toBe($descriptor->sizeBytes)
        ->and($archivePayload['checksum'] ?? null)->toBe($descriptor->checksum)
        ->and($archivePayload['event_id'] ?? null)->toBe($descriptor->eventId)
        ->and(base64_decode((string) ($archivePayload['snapshot'] ?? ''), true))->toBe($snapshot);
});

it('retains the hot blob when the archived source fails descriptor integrity checks', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Archive corruption'],
    ]]);
    $descriptor = $blobStore->persistBackfilledSnapshot('archive-corrupt-doc', 'archive-corrupt-event', $snapshot);
    $permanentKey = snapshotKeyFromUrl($descriptor->snapshotUrl);
    $archivePath = 'cold-storage/crdt-snapshots/archive-corrupt-doc/en/archive-corrupt-event.json';

    Storage::disk('blob-permanent')->put($permanentKey, $snapshot.'-tampered');

    $result = $blobStore->archiveSupersededSnapshot('archive-corrupt-doc', 'en', $descriptor);

    expect($result->status)->toBe('retained_unavailable')
        ->and($result->reason)->toContain('integrity')
        ->and(Storage::disk('blob-permanent')->exists($permanentKey))->toBeTrue()
        ->and(Storage::disk('blob-archive')->exists($archivePath))->toBeFalse();
});

it('retains the hot blob when the archived source passes checksum but fails CRDT decode', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $corruptSnapshot = json_encode([
        'format' => 'photon-yjs-snapshot',
        'version' => 1,
        'root' => [
            'order' => ['hero'],
        ],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $permanentKey = 'crdt-snapshots/archive-semantic-corrupt-doc/archive-semantic-corrupt-event/snapshot.json';
    $snapshotUrl = Storage::disk('blob-permanent')->url($permanentKey);
    $descriptor = new DocumentBodySnapshotDescriptor(
        snapshotUrl: $snapshotUrl,
        sizeBytes: strlen($corruptSnapshot),
        checksum: hash('sha256', $corruptSnapshot),
        eventId: 'archive-semantic-corrupt-event',
    );
    $archivePath = 'cold-storage/crdt-snapshots/archive-semantic-corrupt-doc/en/archive-semantic-corrupt-event.json';

    Storage::disk('blob-permanent')->put($permanentKey, $corruptSnapshot);

    $result = $blobStore->archiveSupersededSnapshot('archive-semantic-corrupt-doc', 'en', $descriptor);

    expect($result->status)->toBe('retained_unavailable')
        ->and($result->reason)->toContain('integrity')
        ->and(Storage::disk('blob-permanent')->exists($permanentKey))->toBeTrue()
        ->and(Storage::disk('blob-archive')->exists($archivePath))->toBeFalse();
});

it('returns retained_unavailable when the superseded source blob cannot be read', function (): void {
    $blobStore = app(YDocBlobStore::class);
    $snapshot = app(YDocSnapshotter::class)->encodeBlocks([[
        'id' => 'hero',
        'module' => 'marketing-demo',
        'type' => 'hero-spotlight',
        'props' => ['title' => 'Archive missing source'],
    ]]);
    $descriptor = $blobStore->persistBackfilledSnapshot('archive-missing-doc', 'archive-missing-event', $snapshot);
    $permanentKey = snapshotKeyFromUrl($descriptor->snapshotUrl);
    $archivePath = 'cold-storage/crdt-snapshots/archive-missing-doc/en/archive-missing-event.json';

    Storage::disk('blob-permanent')->delete($permanentKey);

    $result = $blobStore->archiveSupersededSnapshot('archive-missing-doc', 'en', $descriptor);

    expect($result->status)->toBe('retained_unavailable')
        ->and($result->reason)->toContain('unavailable')
        ->and(Storage::disk('blob-archive')->exists($archivePath))->toBeFalse();
});
