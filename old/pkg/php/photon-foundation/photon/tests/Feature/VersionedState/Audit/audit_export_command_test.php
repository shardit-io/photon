<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\HasPiiSubjects;

uses(RefreshDatabase::class);

final class AuditExportCommandFixtureEvent extends Event implements HasPiiSubjects
{
    public function __construct(
        public readonly string $profileId,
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

beforeEach(function (): void {
    app(EventTypeRegistry::class)->register(AuditExportCommandFixtureEvent::class);
});

function appendAuditExportCommandFixtureEvent(): void
{
    app(EventStore::class)->append(
        new AuditExportCommandFixtureEvent(
            profileId: 'profile-command-1',
            email: EncryptedField::of('grace@example.test', 'profile-command-1'),
            eventId: 'event-command-1',
            metadata: new EventMetadata(actor: 'Admin:user-55|Grace Hopper'),
        ),
        'profile',
        'profile-command-1',
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-01 08:00:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-01 08:00:00 UTC'),
        ),
    );
}

it('denies audit export commands by default in console context', function (): void {
    appendAuditExportCommandFixtureEvent();

    $exitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-01',
        '--to' => '2026-05-01',
        '--format' => 'json',
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('Audit compliance export is denied in console context.');
});

it('rejects invalid recorded-at ranges before export work starts', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    $exitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-03',
        '--to' => '2026-05-01',
        '--format' => 'json',
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('The audit export range is invalid');
});

it('writes the requested json export artifact to stdout when console access is enabled', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);
    appendAuditExportCommandFixtureEvent();

    $exitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-01',
        '--to' => '2026-05-01',
        '--format' => 'json',
    ]);

    $rows = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exitCode)->toBe(0)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['recorded_at'])->toBe('2026-05-01T08:00:00.000000Z')
        ->and($rows[0]['payload']['email'])->toBe([
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'masked',
        ]);
});
