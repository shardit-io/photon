<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\Events\PiiSubjectErased;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Symfony\Component\Process\Process;
use Tests\Support\TestingDatabaseScope;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\DirectMessageSent;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\ProfileRegistered;

beforeEach(function (): void {
    app(EventTypeRegistry::class)->register(ProfileRegistered::class);
    app(EventTypeRegistry::class)->register(DirectMessageSent::class);
    app(EventTypeRegistry::class)->register(PiiSubjectErased::class);

    File::deleteDirectory(storage_path('app/photon/pii-erasure-reports'));

    DB::table('photon_pii_erasure_marker_dedupes')->delete();
    DB::table('photon_pii_subject_event_links')->delete();
    DB::table('pii_keys')->delete();
    DB::table('photon_events')->where('event_type', PiiSubjectErased::class)->delete();
});

it('denies console erasure before destroying the subject key', function (): void {
    appendPiiEraseFixtureEvents();

    expect(app(PiiKeyStore::class)->isDestroyed('subject-sender'))->toBeFalse();

    $exitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exitCode)->toBe(1)
        ->and($payload['error'])->toBe('Photon compliance operations are denied in console context.')
        ->and(app(PiiKeyStore::class)->isDestroyed('subject-sender'))->toBeFalse();
});

it('writes one narrow erasure marker, exposes it through audit export, and dedupes reruns', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    $fixture = appendPiiEraseFixtureEvents();

    $exitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $report = json_decode((string) file_get_contents($payload['report_path']), true, flags: JSON_THROW_ON_ERROR);
    $rows = piiEraseReportRows($payload['report_rows_path']);
    $markerRow = DB::table('photon_events')
        ->where('event_type', PiiSubjectErased::class)
        ->where('aggregate_id', $fixture['message_id'])
        ->first();
    $markerMetadata = json_decode((string) $markerRow->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($exitCode)->toBe(0)
        ->and($payload['subject'])->toBe('subject-sender')
        ->and($payload['summary'])->toMatchArray([
            'events_scanned' => 1,
            'markers_written' => 1,
            'already_marked' => 0,
            'failed' => 0,
        ])
        ->and(File::exists($payload['report_path']))->toBeTrue()
        ->and(File::exists($payload['report_rows_path']))->toBeTrue()
        ->and($report['subject'])->toBe('subject-sender')
        ->and($report['rows_path'])->toBe($payload['report_rows_path'])
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['status'])->toBe('marked')
        ->and($rows[0]['fields'])->toBe(['senderBody'])
        ->and($rows[0]['erased_at'])->toBe($markerMetadata['erased_at'])
        ->and(app(PiiKeyStore::class)->isDestroyed('subject-sender'))->toBeTrue()
        ->and(app(PiiKeyStore::class)->isDestroyed('subject-recipient'))->toBeFalse()
        ->and($markerMetadata['is_correction'])->toBeTrue()
        ->and($markerMetadata['corrects_event_id'])->toBe($fixture['message_event_id'])
        ->and($markerMetadata['erased'])->toBeTrue()
        ->and($markerMetadata['erased_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/')
        ->and($markerMetadata['erased_subject'])->toBe('subject-sender')
        ->and($markerMetadata['erased_fields'])->toBe(['senderBody']);

    $auditExitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-01',
        '--to' => '2026-05-31',
        '--format' => 'json',
    ]);

    $auditRows = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $auditMarker = collect($auditRows)->firstWhere('event_id', $markerRow->event_id);
    $auditMessage = collect($auditRows)->firstWhere('event_id', $fixture['message_event_id']);

    expect($auditExitCode)->toBe(0)
        ->and($auditMarker)->not->toBeNull()
        ->and($auditMarker['erased'])->toBeTrue()
        ->and($auditMarker['erased_at'])->toBe($markerMetadata['erased_at'])
        ->and($auditMarker['erased_subject'])->toBe('subject-sender')
        ->and($auditMarker['erased_fields'])->toBe(['senderBody'])
        ->and($auditMarker['payload'])->toBe([])
        ->and($auditMessage['payload']['senderBody'])->toBe([
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'shredded',
        ])
        ->and($auditMessage['payload']['recipientCopy'])->toBe([
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'masked',
        ]);

    $csvExitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-01',
        '--to' => '2026-05-31',
        '--format' => 'csv',
    ]);

    $csvRows = piiAuditExportCsvRows(Artisan::output());
    $csvHeader = $csvRows[0];
    $csvMarker = piiAuditExportCsvRowByEventId($csvRows, (string) $markerRow->event_id);

    expect($csvExitCode)->toBe(0)
        ->and($csvHeader)->toContain('erased', 'erased_at', 'erased_subject', 'erased_fields')
        ->and(array_slice($csvHeader, 25, 4))->toBe(['erased', 'erased_at', 'erased_subject', 'erased_fields'])
        ->and($csvMarker)->not->toBeNull()
        ->and($csvMarker['erased'])->toBe('true')
        ->and($csvMarker['erased_at'])->toBe($markerMetadata['erased_at'])
        ->and($csvMarker['erased_subject'])->toBe('subject-sender')
        ->and($csvMarker['erased_fields'])->toBe('["senderBody"]');

    $rerunExitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $rerun = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($rerunExitCode)->toBe(0)
        ->and($rerun['summary'])->toMatchArray([
            'events_scanned' => 1,
            'markers_written' => 0,
            'already_marked' => 1,
            'failed' => 0,
        ])
        ->and(collect(piiEraseReportRows($rerun['report_rows_path']))->firstWhere('status', 'already_marked')['erased_at'] ?? null)->toBe($markerMetadata['erased_at'])
        ->and(DB::table('photon_events')->where('event_type', PiiSubjectErased::class)->count())->toBe(1);
});

it('ignores forged marker metadata on another aggregate and still appends the real marker', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    $fixture = appendPiiEraseFixtureEvents();
    $spoofAggregateId = (string) Str::uuid7();
    $store = app(EventStore::class);

    $store->append(
        new PiiSubjectErased(metadata: new EventMetadata(
            isCorrection: true,
            correctsEventId: $fixture['message_event_id'],
            erased: true,
            erasedAt: new DateTimeImmutable('2026-05-03 10:00:00 UTC'),
            erasedSubject: 'subject-sender',
            erasedFields: ['senderBody'],
        )),
        'spoof',
        $spoofAggregateId,
        0,
    );

    $exitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exitCode)->toBe(0)
        ->and($payload['summary'])->toMatchArray([
            'markers_written' => 1,
            'already_marked' => 0,
            'failed' => 0,
        ])
            ->and(DB::table('photon_events')
                ->where('event_type', PiiSubjectErased::class)
                ->where('aggregate_type', 'dm')
                ->where('aggregate_id', $fixture['message_id'])
                ->count())->toBe(1)
        ->and(DB::table('photon_events')
            ->where('event_type', PiiSubjectErased::class)
            ->where('aggregate_type', 'spoof')
            ->where('aggregate_id', $spoofAggregateId)
            ->count())->toBe(1);
});

it('dedupes concurrent erasure runs on the same subject without duplicate markers', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    appendPiiEraseFixtureEvents();

    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $scopeToken = TestingDatabaseScope::current()['token'] ?? (string) getmypid();
    $first = runPiiEraseCommandProcess('subject-sender', $scopeToken);
    $second = runPiiEraseCommandProcess('subject-sender', $scopeToken);

    $first->start();
    $second->start();

    $firstExitCode = $first->wait();
    $secondExitCode = $second->wait();

    $firstPayload = json_decode(trim((string) $first->getOutput()), true, flags: JSON_THROW_ON_ERROR);
    $secondPayload = json_decode(trim((string) $second->getOutput()), true, flags: JSON_THROW_ON_ERROR);

    expect($firstExitCode)->toBe(0, $first->getErrorOutput().$first->getOutput())
        ->and($secondExitCode)->toBe(0, $second->getErrorOutput().$second->getOutput())
        ->and($firstPayload)->toHaveKey('summary')
        ->and($secondPayload)->toHaveKey('summary');

    $markersWritten = (int) ($firstPayload['summary']['markers_written'] ?? 0) + (int) ($secondPayload['summary']['markers_written'] ?? 0);
    $alreadyMarked = (int) ($firstPayload['summary']['already_marked'] ?? 0) + (int) ($secondPayload['summary']['already_marked'] ?? 0);

    expect($markersWritten)->toBe(1)
        ->and($alreadyMarked)->toBe(1)
        ->and(DB::table('photon_events')
            ->where('event_type', PiiSubjectErased::class)
            ->count())->toBe(1)
        ->and(DB::table('photon_pii_erasure_marker_dedupes')
            ->where('erased_subject', 'subject-sender')
            ->count())->toBe(1);
});

it('uses indexed subject lookups to stay bounded on large sparse history and reruns', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    appendPiiEraseFixtureEvents();
    seedUnrelatedPiiHistory(3000);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $firstExitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $firstPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $firstQueries = collect(DB::getQueryLog())->pluck('query')->map(
        static fn (mixed $query): string => strtolower((string) $query),
    );

    DB::disableQueryLog();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $rerunExitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $rerunPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rerunQueries = collect(DB::getQueryLog())->pluck('query')->map(
        static fn (mixed $query): string => strtolower((string) $query),
    );

    DB::disableQueryLog();

    expect($firstExitCode)->toBe(0)
        ->and($firstPayload['summary'])->toMatchArray([
            'events_scanned' => 1,
            'markers_written' => 1,
            'already_marked' => 0,
            'failed' => 0,
        ])
        ->and($rerunExitCode)->toBe(0)
        ->and($rerunPayload['summary'])->toMatchArray([
            'events_scanned' => 1,
            'markers_written' => 0,
            'already_marked' => 1,
            'failed' => 0,
        ])
        ->and($firstQueries->count())->toBeLessThanOrEqual(50)
        ->and($rerunQueries->count())->toBeLessThanOrEqual(50)
        ->and($firstQueries->contains(static fn (string $query): bool => str_contains($query, 'photon_pii_subject_event_links')))->toBeTrue()
        ->and($rerunQueries->contains(static fn (string $query): bool => str_contains($query, 'photon_pii_subject_event_links')))->toBeTrue()
        ->and($firstQueries->contains(static fn (string $query): bool => str_contains($query, 'jsonb_exists(payload')))->toBeFalse()
        ->and($rerunQueries->contains(static fn (string $query): bool => str_contains($query, 'jsonb_exists(payload')))->toBeFalse()
        ->and($firstQueries->contains(static fn (string $query): bool => str_contains($query, 'select distinct') && str_contains($query, 'event_type')))->toBeFalse()
        ->and($rerunQueries->contains(static fn (string $query): bool => str_contains($query, 'select distinct') && str_contains($query, 'event_type')))->toBeFalse();
});

it('escapes CSV cells for formula-like erased subjects', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    $store = app(EventStore::class);
    $aggregateId = (string) Str::uuid7();
    $erasureSubject = '=SUM(A1)';

    $store->append(
        new DirectMessageSent(
            messageId: $aggregateId,
            senderBody: EncryptedField::of('private hello', $erasureSubject),
            recipientCopy: EncryptedField::of('private reply', 'subject-recipient'),
            subjects: ['senderBody' => $erasureSubject, 'recipientCopy' => 'subject-recipient'],
        ),
        'dm',
        $aggregateId,
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-04 09:15:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-04 09:15:00 UTC'),
        ),
    );

    $exitCode = Artisan::call('photon:pii:erase', [
        'subject' => $erasureSubject,
        '--json' => true,
    ]);

    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $markerRow = DB::table('photon_events')
        ->where('aggregate_type', 'dm')
        ->where('aggregate_id', $aggregateId)
        ->where('event_type', PiiSubjectErased::class)
        ->orderBy('append_order')
        ->first();

    $csvExitCode = Artisan::call('photon:audit:export', [
        '--from' => '2026-05-01',
        '--to' => '2026-05-31',
        '--format' => 'csv',
    ]);

    $csvRows = piiAuditExportCsvRows(Artisan::output());
    $csvMarker = piiAuditExportCsvRowByEventId($csvRows, (string) $markerRow->event_id);

    expect($exitCode)->toBe(0)
        ->and($payload['subject'])->toBe($erasureSubject)
        ->and($payload['summary']['markers_written'])->toBe(1)
        ->and(app(PiiKeyStore::class)->isDestroyed($erasureSubject))->toBeTrue()
        ->and($csvExitCode)->toBe(0)
        ->and($csvMarker)->not->toBeNull()
        ->and($csvMarker['erased_subject'] ?? null)->toBe("'".$erasureSubject);
});

it('fails closed before shredding when the report sink is not writable', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    appendPiiEraseFixtureEvents();
    $reportDirectory = storage_path('app/photon/pii-erasure-reports');
    File::ensureDirectoryExists($reportDirectory);
    chmod($reportDirectory, 0555);

    try {
        $exitCode = Artisan::call('photon:pii:erase', [
            'subject' => 'subject-sender',
            '--json' => true,
        ]);

        $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        expect($exitCode)->toBe(1)
            ->and($payload['error'])->toBe('Photon PII erasure report storage is unavailable.')
            ->and(app(PiiKeyStore::class)->isDestroyed('subject-sender'))->toBeFalse()
            ->and(DB::table('photon_events')->where('event_type', PiiSubjectErased::class)->count())->toBe(0);
    } finally {
        chmod($reportDirectory, 0755);
        File::deleteDirectory($reportDirectory);
    }
});

it('records row-level candidate failures in the report instead of aborting the subject run', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);

    $fixture = appendPiiEraseFixtureEvents();

    DB::table('photon_pii_subject_event_links')->insert([
        'subject' => 'subject-sender',
        'event_id' => (string) Str::uuid7(),
        'aggregate_type' => 'dm',
        'aggregate_id' => (string) Str::uuid7(),
        'event_type' => DirectMessageSent::class,
        'append_order' => ((int) DB::table('photon_events')->max('append_order')) + 1,
        'field_name' => 'senderBody',
        'created_at' => '2026-05-04 00:00:00.000000+00',
        'updated_at' => '2026-05-04 00:00:00.000000+00',
    ]);

    $exitCode = Artisan::call('photon:pii:erase', [
        'subject' => 'subject-sender',
        '--json' => true,
    ]);

    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $rows = piiEraseReportRows($payload['report_rows_path']);
    $failed = collect($rows)->firstWhere('status', 'failed');
    $marked = collect($rows)->firstWhere('status', 'marked');

    expect($exitCode)->toBe(1)
        ->and($payload['summary'])->toMatchArray([
            'events_scanned' => 2,
            'markers_written' => 1,
            'already_marked' => 0,
            'failed' => 1,
        ])
        ->and($failed)->not->toBeNull()
        ->and($failed['stage'])->toBe('source_lookup')
        ->and($failed['reason'])->toBe('The indexed source event could not be found on the expected aggregate stream.')
        ->and($marked)->not->toBeNull()
        ->and($marked['event_id'])->toBe($fixture['message_event_id']);
});

/**
 * @return array{profile_id:string,message_id:string,message_event_id:string}
 */
function appendPiiEraseFixtureEvents(): array
{
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $messageId = (string) Str::uuid7();
    $messageEventId = (string) Str::uuid7();

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('ada@example.test', $profileId),
            fullName: EncryptedField::of('Ada Lovelace', $profileId),
            createdAtIso: '2026-05-01T08:00:00Z',
        ),
        'profile',
        $profileId,
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-01 08:00:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-01 08:00:00 UTC'),
        ),
    );

    $store->append(
        new DirectMessageSent(
            messageId: $messageId,
            senderBody: EncryptedField::of('private hello', 'subject-sender'),
            recipientCopy: EncryptedField::of('private reply', 'subject-recipient'),
            subjects: ['senderBody' => 'subject-sender', 'recipientCopy' => 'subject-recipient'],
            eventId: $messageEventId,
        ),
        'dm',
        $messageId,
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-03 09:15:00 UTC'),
            recordedAt: new DateTimeImmutable('2026-05-03 09:15:00 UTC'),
        ),
    );

    return [
        'profile_id' => $profileId,
        'message_id' => $messageId,
        'message_event_id' => $messageEventId,
    ];
}

function seedUnrelatedPiiHistory(int $count): void
{
    $appendOrder = ((int) DB::table('photon_events')->max('append_order')) + 1;
    $eventRows = [];
    $indexRows = [];

    for ($i = 0; $i < $count; $i++, $appendOrder++) {
        $eventId = (string) Str::uuid7();
        $aggregateId = (string) Str::uuid7();
        $timestamp = sprintf('2026-05-03 10:%02d:00.000000+00', $i % 60);

        $eventRows[] = [
            'event_id' => $eventId,
            'append_order' => $appendOrder,
            'aggregate_type' => 'noise',
            'aggregate_id' => $aggregateId,
            'aggregate_version' => 1,
            'event_type' => 'noise.fixture',
            'schema_version' => 1,
            'payload' => json_encode(['noise' => $i], JSON_THROW_ON_ERROR),
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'parent_event_id' => null,
            'release_id' => null,
            'operation_id' => null,
            'correlation_id' => null,
            'effective_at' => $timestamp,
            'recorded_at' => $timestamp,
            'bumps_aggregate_version' => true,
        ];

        $indexRows[] = [
            'subject' => 'noise-subject-'.$i,
            'event_id' => $eventId,
            'aggregate_type' => 'noise',
            'aggregate_id' => $aggregateId,
            'event_type' => 'noise.fixture',
            'append_order' => $appendOrder,
            'field_name' => 'noiseField',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];

        // Insert synthetic rows directly so the benchmark exercises erase lookup cost,
        // not fixture-seeding overhead from projector/outbox work.
        if (count($eventRows) === 500) {
            DB::table('photon_events')->insert($eventRows);
            DB::table('photon_pii_subject_event_links')->insert($indexRows);
            $eventRows = [];
            $indexRows = [];
        }
    }

    if ($eventRows !== []) {
        DB::table('photon_events')->insert($eventRows);
        DB::table('photon_pii_subject_event_links')->insert($indexRows);
    }
}

/**
 * @return list<array<string, mixed>>
 */
function piiEraseReportRows(string $path): array
{
    $rows = [];

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $rows[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }

    return $rows;
}

/**
 * @return list<list<string>>
 */
function piiAuditExportCsvRows(string $contents): array
{
    $rows = [];
    $handle = fopen('php://temp', 'w+');

    if ($handle === false) {
        throw new RuntimeException('Unable to open a temporary stream for CSV parsing.');
    }

    fwrite($handle, $contents);
    rewind($handle);

    while (($row = fgetcsv($handle)) !== false) {
        $rows[] = array_map(static fn (?string $value): string => $value ?? '', $row);
    }

    fclose($handle);

    return $rows;
}

/**
 * @param  list<list<string>>  $rows
 * @return array<string, string>|null
 */
function piiAuditExportCsvRowByEventId(array $rows, string $eventId): ?array
{
    $header = $rows[0] ?? null;

    if ($header === null) {
        return null;
    }

    foreach (array_slice($rows, 1) as $row) {
        $mapped = array_combine($header, $row);

        if ($mapped === false) {
            continue;
        }

        if (($mapped['event_id'] ?? null) === $eventId) {
            return $mapped;
        }
    }

    return null;
}

function runPiiEraseCommandProcess(string $subject, string $scopeToken): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('artisan'), 'photon:pii:erase', $subject, '--json'],
        base_path(),
        TestingDatabaseScope::subprocessEnvironment([
            'PHOTON_TEST_SCOPE_TOKEN' => $scopeToken,
            'PHOTON_AUDIT_EXPORT_CONSOLE_ENABLED' => 'true',
        ]),
    );

    $process->setTimeout(600);
    $process->setIdleTimeout(0);

    return $process;
}
