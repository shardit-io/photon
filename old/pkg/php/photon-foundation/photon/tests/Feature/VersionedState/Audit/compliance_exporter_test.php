<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\ComplianceExporter;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\HasPiiSubjects;

uses(RefreshDatabase::class);

final class ComplianceExportProfileRegisteredEvent extends Event implements HasPiiSubjects
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        public readonly EncryptedField $email,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }

    public function getPiiSubjects(): array
    {
        return ['email' => $this->profileId];
    }
}

final class ComplianceExportLegacyImportedEvent extends LegacyDataImportedEvent
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $legacySourceName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

beforeEach(function (): void {
    app(EventTypeRegistry::class)->register(ComplianceExportProfileRegisteredEvent::class);
    app(EventTypeRegistry::class)->register(ComplianceExportLegacyImportedEvent::class);
});

function appendComplianceExportFixtureEvents(): void
{
    $store = app(EventStore::class);

    $store->append(
        new ComplianceExportProfileRegisteredEvent(
            profileId: 'profile-1',
            displayName: 'Ada Lovelace',
            email: EncryptedField::of('ada@example.test', 'profile-1'),
            eventId: 'event-profile-1',
            metadata: new EventMetadata(
                actor: 'Admin:user-1|Alice Example',
                commandId: 'command-1',
                causationId: 'cause-1',
            ),
        ),
        'profile',
        'profile-1',
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-01 10:00:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-01 10:00:00 UTC'),
        ),
    );

    $store->append(
        new ComplianceExportLegacyImportedEvent(
            profileId: 'profile-legacy',
            legacySourceName: 'legacy-profile-row',
            eventId: 'event-profile-legacy',
            metadata: new EventMetadata(
                actor: 'migration:profiles',
                legacySource: 'legacy_profiles',
                importedAt: new DateTimeImmutable('2026-05-02 12:30:00 UTC'),
                originalRecordId: '42',
                isLegacy: true,
            ),
        ),
        'profile',
        'profile-legacy',
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-02 12:30:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-02 12:30:00 UTC'),
        ),
    );
}

it('exports audit rows as structured json with masked payloads and legacy metadata', function (): void {
    appendComplianceExportFixtureEvents();

    $export = app(ComplianceExporter::class)->export(
        new AuditCriteria(
            recordedFrom: new DateTimeImmutable('2026-05-01 00:00:00', new DateTimeZone('UTC')),
            recordedUntil: new DateTimeImmutable('2026-05-02 23:59:59.999999', new DateTimeZone('UTC')),
        ),
        'json',
    );

    $rows = json_decode($export->contents(), true, flags: JSON_THROW_ON_ERROR);

    expect($export->mimeType())->toBe('application/json; charset=UTF-8')
        ->and($rows)->toHaveCount(2)
        ->and(array_column($rows, 'append_order'))->toBe([1, 2])
        ->and($rows[0]['payload']['email'])->toBe([
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'masked',
        ])
        ->and($rows[0]['command_id'])->toBe('command-1')
        ->and($rows[1]['is_legacy'])->toBeTrue()
        ->and($rows[1]['legacy_source'])->toBe('legacy_profiles')
        ->and($rows[1]['imported_at'])->toBe('2026-05-02T12:30:00.000000Z');
});

it('exports csv rows in chronological append order with the same safe payload semantics', function (): void {
    appendComplianceExportFixtureEvents();

    $export = app(ComplianceExporter::class)->export(
        new AuditCriteria(
            recordedFrom: new DateTimeImmutable('2026-05-01 00:00:00', new DateTimeZone('UTC')),
            recordedUntil: new DateTimeImmutable('2026-05-02 23:59:59.999999', new DateTimeZone('UTC')),
        ),
        'csv',
    );

    $lines = array_values(array_filter(array_map('trim', explode("\n", trim($export->contents())))));
    $header = str_getcsv($lines[0]);
    $firstRow = str_getcsv($lines[1]);
    $secondRow = str_getcsv($lines[2]);

    expect($export->mimeType())->toBe('text/csv; charset=UTF-8')
        ->and($header)->toContain('append_order', 'payload')
        ->and($firstRow[0])->toBe('1')
        ->and($firstRow[6])->toBe('1')
        ->and($firstRow[array_key_last($firstRow)])->toContain('"state":"masked"')
        ->and($secondRow[0])->toBe('2')
        ->and($secondRow[18])->toBe('false')
        ->and($secondRow[19])->toBe('true');
});
