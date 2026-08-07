<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Pii\Events\PiiSubjectErased;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Init\Photon\VersionedState\Pii\PiiSubjectEventIndex;

final class PiiEraseCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    private const REPORT_DIRECTORY = 'app/photon/pii-erasure-reports';

    private const DEDUPE_TABLE = 'photon_pii_erasure_marker_dedupes';

    private const DEDUPE_VIOLATION_CODES = ['23505', '23000'];

    protected $signature = 'photon:pii:erase
        {subject : PII subject identifier to crypto-shred and mark.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Destroy one PII subject key, append erasure markers, and write a compliance report.';

    public function handle(
        ComplianceExportConsoleAccess $access,
        PiiKeyStore $keyStore,
        EventStore $eventStore,
    ): int {
        $subject = trim((string) $this->argument('subject'));
        $json = (bool) $this->option('json');

        if (! $access->canExport()) {
            return $this->renderStructuredFailure('Photon compliance operations are denied in console context.', $json);
        }

        if ($subject === '') {
            return $this->renderStructuredFailure('PII subject must be a non-empty string.', $json);
        }

        $reportId = (string) Str::uuid7();

        try {
            $reportFiles = $this->initializeReportFiles($reportId);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        if (! Schema::hasTable(self::DEDUPE_TABLE)) {
            return $this->renderStructuredFailure('PII erasure marker dedupe table is not available.', $json);
        }

        if (! Schema::hasTable(PiiSubjectEventIndex::TABLE)) {
            return $this->renderStructuredFailure('PII subject-event index is not available.', $json);
        }

        try {
            $keyStore->destroy($subject);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $generatedAt = $this->timestamp(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $summary = [
            'events_scanned' => 0,
            'markers_written' => 0,
            'already_marked' => 0,
            'failed' => 0,
        ];

        try {
            foreach ($this->candidateRowsForErasure($subject) as $row) {
                $summary['events_scanned']++;

                $erasedFields = $this->canonicalErasedFields(
                    json_decode((string) $row->erased_fields_json, true, flags: JSON_THROW_ON_ERROR),
                );
                $candidateBase = [
                    'event_id' => (string) $row->event_id,
                    'event_type' => (string) $row->event_type,
                    'aggregate_type' => (string) $row->aggregate_type,
                    'aggregate_id' => (string) $row->aggregate_id,
                    'append_order' => (int) $row->append_order,
                    'fields' => $erasedFields,
                ];

                if (((int) $row->source_row_count) < 1) {
                    $summary['failed']++;
                    $this->appendReportRow($reportFiles['rows'], [
                        ...$candidateBase,
                        'status' => 'failed',
                        'stage' => 'source_lookup',
                        'reason' => 'The indexed source event could not be found on the expected aggregate stream.',
                    ]);

                    continue;
                }

                try {
                    $outcome = $this->appendOrReuseMarker(
                        eventId: (string) $row->event_id,
                        aggregateType: (string) $row->aggregate_type,
                        aggregateId: (string) $row->aggregate_id,
                        subject: $subject,
                        fields: $erasedFields,
                        eventStore: $eventStore,
                    );

                    if ($outcome['status'] === 'marked') {
                        $summary['markers_written']++;
                    } else {
                        $summary['already_marked']++;
                    }

                    $this->appendReportRow($reportFiles['rows'], [
                        ...$candidateBase,
                        ...$outcome,
                    ]);
                } catch (\Throwable $exception) {
                    $summary['failed']++;
                    $this->appendReportRow($reportFiles['rows'], [
                        ...$candidateBase,
                        'status' => 'failed',
                        'stage' => 'append',
                        'reason' => $exception->getMessage(),
                    ]);
                }
            }

            $reportPath = $this->writeSummaryReport($reportFiles['summary'], [
                'report_id' => $reportId,
                'generated_at' => $generatedAt,
                'subject' => $subject,
                'summary' => $summary,
                'rows_path' => $reportFiles['rows'],
            ]);
        } catch (\Throwable $exception) {
            return $this->renderStructuredFailure($exception->getMessage(), $json);
        }

        $payload = [
            'subject' => $subject,
            'report_id' => $reportId,
            'report_path' => $reportPath,
            'report_rows_path' => $reportFiles['rows'],
            'summary' => $summary,
        ];

        $exitCode = $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;

        return $this->renderStructuredSuccess($payload, $json, function () use ($payload): void {
            $this->line(sprintf(
                'PII erasure for [%s]: %d scanned, %d markers written, %d already marked, %d failed.',
                $payload['subject'],
                $payload['summary']['events_scanned'],
                $payload['summary']['markers_written'],
                $payload['summary']['already_marked'],
                $payload['summary']['failed'],
            ));
            $this->line('Report: '.$payload['report_path']);
        }, $exitCode);
    }

    /**
     * @return iterable<object{event_id:string,event_type:string,aggregate_type:string,aggregate_id:string,append_order:int,erased_fields_json:string,source_row_count:int}>
     */
    private function candidateRowsForErasure(string $subject): iterable
    {
        return DB::table(PiiSubjectEventIndex::TABLE.' as link')
            ->leftJoin(EventStore::TABLE.' as source', function ($join): void {
                $join->on('source.event_id', '=', 'link.event_id')
                    ->on('source.aggregate_type', '=', 'link.aggregate_type')
                    ->on('source.aggregate_id', '=', 'link.aggregate_id')
                    ->on('source.event_type', '=', 'link.event_type');
            })
            ->where('link.subject', $subject)
            ->groupBy('link.event_id', 'link.event_type', 'link.aggregate_type', 'link.aggregate_id')
            ->select([
                'link.event_id',
                'link.event_type',
                'link.aggregate_type',
                'link.aggregate_id',
            ])
            ->selectRaw('MIN(link.append_order) as append_order')
            ->selectRaw('json_agg(link.field_name ORDER BY link.field_name) as erased_fields_json')
            ->selectRaw('COUNT(source.event_id) as source_row_count')
            ->orderBy('append_order')
            ->orderBy('link.event_id')
            ->cursor();
    }

    /**
     * @param  array<string>  $fields
     * @return array{status: 'marked'|'already_marked', marker_event_id: string, erased_at: ?string, erased_fields: list<string>}
     * @throws \Throwable
     */
    private function appendOrReuseMarker(
        string $eventId,
        string $aggregateType,
        string $aggregateId,
        string $subject,
        array $fields,
        EventStore $eventStore,
    ): array {
        $erasedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $erasedFields = $this->canonicalErasedFields($fields);
        $signature = $this->erasedFieldsSignature($erasedFields);
        $markerEventId = (string) Str::uuid7();

        $marker = new PiiSubjectErased(eventId: $markerEventId, metadata: new EventMetadata(
            isCorrection: true,
            correctsEventId: $eventId,
            erased: true,
            erasedAt: $erasedAt,
            erasedSubject: $subject,
            erasedFields: $erasedFields,
        ));

        try {
            DB::transaction(function () use (
                $marker,
                $markerEventId,
                $aggregateType,
                $aggregateId,
                $eventId,
                $subject,
                $signature,
                $eventStore,
                $erasedAt,
            ): void {
                $this->reserveDedupeSlot(
                    aggregateType: $aggregateType,
                    aggregateId: $aggregateId,
                    correctsEventId: $eventId,
                    erasedSubject: $subject,
                    signature: $signature,
                    markerEventId: $markerEventId,
                    erasedAt: $erasedAt,
                );

                $eventStore->append(
                    $marker,
                    $aggregateType,
                    $aggregateId,
                    null,
                );
            });

            return [
                'status' => 'marked',
                'marker_event_id' => $markerEventId,
                'erased_at' => $this->timestamp($erasedAt),
                'erased_fields' => $erasedFields,
            ];
        } catch (QueryException $exception) {
            if (! $this->isDedupeConflict($exception)) {
                throw $exception;
            }
        }

        $existing = $this->findExistingDedupeRecord(
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            correctsEventId: $eventId,
            erasedSubject: $subject,
            signature: $signature,
        );

        if ($existing !== null) {
            return [
                'status' => 'already_marked',
                'marker_event_id' => $existing['marker_event_id'],
                'erased_at' => $this->formatErasedAt($existing['erased_at']),
                'erased_fields' => $erasedFields,
            ];
        }

        throw new \RuntimeException('Unable to determine erasure marker dedupe state.');
    }

    private function reserveDedupeSlot(
        string $aggregateType,
        string $aggregateId,
        string $correctsEventId,
        string $erasedSubject,
        string $signature,
        string $markerEventId,
        DateTimeImmutable $erasedAt,
    ): void {
        DB::table(self::DEDUPE_TABLE)->insert([
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'corrects_event_id' => $correctsEventId,
            'erased_subject' => $erasedSubject,
            'erased_fields_signature' => $signature,
            'marker_event_id' => $markerEventId,
            'erased_at' => $this->timestamp($erasedAt),
            'created_at' => $this->timestamp($erasedAt),
            'updated_at' => $this->timestamp($erasedAt),
        ]);
    }

    private function isDedupeConflict(QueryException $exception): bool
    {
        $code = $exception->errorInfo[0] ?? null;

        return in_array((string) $code, self::DEDUPE_VIOLATION_CODES, true);
    }

    /**
     * @return array{marker_event_id:string,erased_at:?string}|null
     */
    private function findExistingDedupeRecord(
        string $aggregateType,
        string $aggregateId,
        string $correctsEventId,
        string $erasedSubject,
        string $signature,
    ): ?array {
        $row = DB::table(self::DEDUPE_TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('corrects_event_id', $correctsEventId)
            ->where('erased_subject', $erasedSubject)
            ->where('erased_fields_signature', $signature)
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'marker_event_id' => (string) $row->marker_event_id,
            'erased_at' => $row->erased_at instanceof \DateTimeInterface ? $this->timestamp(
                DateTimeImmutable::createFromInterface($row->erased_at),
            ) : (string) $row->erased_at,
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function canonicalErasedFields(array $fields): array
    {
        return EventMetadata::fromArray([
            'erased_fields' => $fields,
        ])->erasedFields;
    }

    /**
     * @param  list<string>  $fields
     */
    private function erasedFieldsSignature(array $fields): string
    {
        return (string) json_encode($this->canonicalErasedFields($fields), JSON_THROW_ON_ERROR);
    }

    private function formatErasedAt(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return (new DateTimeImmutable($value->format('Y-m-d\TH:i:s.u\Z')))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.u\Z');
        }

        if (is_string($value)) {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        }

        return null;
    }

    /**
     * @return array{summary:string,rows:string}
     */
    private function initializeReportFiles(string $reportId): array
    {
        $directory = storage_path(self::REPORT_DIRECTORY);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Photon PII erasure report storage is unavailable.');
        }

        if (! is_writable($directory)) {
            throw new \RuntimeException('Photon PII erasure report storage is unavailable.');
        }

        $paths = [
            'summary' => $directory.'/'.$reportId.'.json',
            'rows' => $directory.'/'.$reportId.'.rows.ndjson',
        ];

        $this->writeReportFile($paths['summary'], '');
        $this->writeReportFile($paths['rows'], '');

        return $paths;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeSummaryReport(string $path, array $payload): string
    {
        $this->writeReportFile($path, $this->prettyJson($payload));

        return $path;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function appendReportRow(string $path, array $row): void
    {
        $this->writeReportFile(
            $path,
            (string) json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL,
            true,
        );
    }

    private function timestamp(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    private function writeReportFile(string $path, string $contents, bool $append = false): void
    {
        $flags = $append ? FILE_APPEND : 0;
        $bytes = @file_put_contents($path, $contents, $flags);

        if ($bytes === false) {
            throw new \RuntimeException('Photon PII erasure report storage is unavailable.');
        }
    }
}
