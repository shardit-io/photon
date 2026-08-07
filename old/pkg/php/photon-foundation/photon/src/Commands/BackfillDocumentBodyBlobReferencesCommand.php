<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepair;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepairCoordinator;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;

final class BackfillDocumentBodyBlobReferencesCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    /**
     * @var array<string, int>
     */
    private array $finalProjectionRowsCache = [];

    private const REPORT_DIRECTORY = 'app/photon/document-body-backfill-reports';

    private const BACKFILL_METADATA_KEY = 'document_body_blob_backfill';

    private const INLINE_PREFIX = 'inline://';

    protected $signature = 'photon:document-body:backfill-blob-references
        {--aggregate-id= : Restrict processing to one document_body aggregate id.}
        {--chunk=100 : Number of photon_events rows to inspect per batch.}
        {--dry-run : Report candidate rows without mutating photon_events or blob storage.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Rewrite legacy inline DocumentBodyApplied rows to blob-reference payloads and stamp audit metadata.';

    public function handle(
        YDocBlobStore $blobStore,
        DocumentBodyBackfillProjectionRepairCoordinator $projectionRepairCoordinator,
    ): int {
        $chunk = max(1, (int) $this->option('chunk'));
        $aggregateId = trim((string) $this->option('aggregate-id'));
        $dryRun = (bool) $this->option('dry-run');
        $json = (bool) $this->option('json');
        $reportId = Str::uuid7()->toString();
        $reportGeneratedAt = now()->utc()->format('Y-m-d\TH:i:s.u\Z');
        $reportFiles = $this->initializeReportFiles($reportId);
        $this->finalProjectionRowsCache = [];
        $cursor = 0;
        $summary = [
            'inspected' => 0,
            'backfilled' => 0,
            'would_backfill' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        do {
            $batch = $this->candidateQuery($aggregateId, $cursor, $chunk)->get();
            $finalProjectionRows = $dryRun ? [] : $this->finalProjectionRowsForBatch($batch);

            foreach ($batch as $row) {
                $cursor = max($cursor, (int) $row->append_order);
                $result = $this->processRow(
                    $blobStore,
                    $projectionRepairCoordinator,
                    $row,
                    $dryRun,
                    $reportGeneratedAt,
                    $reportId,
                    $finalProjectionRows,
                );
                $reportableResult = $result;
                unset($reportableResult['projection_repair']);
                $this->appendReportRow($reportFiles['rows_path'], $reportableResult);
                $summary['inspected']++;

                if ($result['status'] === 'backfilled') {
                    $summary['backfilled']++;
                } elseif ($result['status'] === 'would_backfill') {
                    $summary['would_backfill']++;
                } elseif ($result['status'] === 'failed') {
                    $summary['failed']++;
                } else {
                    $summary['skipped']++;
                }
            }
        } while ($batch->count() === $chunk);

        $reportPath = $this->writeSummaryReport($reportFiles['summary_path'], [
            'report_id' => $reportId,
            'generated_at' => $reportGeneratedAt,
            'options' => [
                'aggregate_id' => $aggregateId !== '' ? $aggregateId : null,
                'chunk' => $chunk,
                'dry_run' => $dryRun,
            ],
            'summary' => $summary,
            'rows_path' => $reportFiles['rows_path'],
        ]);

        $payload = [
            'report_id' => $reportId,
            'report_path' => $reportPath,
            'report_rows_path' => $reportFiles['rows_path'],
            'summary' => $summary,
        ];
        $exitCode = $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;

        return $this->renderStructuredSuccess($payload, $json, function () use ($reportPath, $summary): void {
            $this->line(sprintf(
                'Document body blob backfill: %d inspected, %d backfilled, %d would backfill, %d skipped, %d failed.',
                $summary['inspected'],
                $summary['backfilled'],
                $summary['would_backfill'],
                $summary['skipped'],
                $summary['failed'],
            ));
            $this->line('Report: '.$reportPath);
        }, $exitCode);
    }

    private function candidateQuery(string $aggregateId, int $cursor, int $chunk)
    {
        $query = DB::table(EventStore::TABLE)
            ->select([
                EventStore::TABLE.'.event_id',
                EventStore::TABLE.'.append_order',
                EventStore::TABLE.'.aggregate_id',
                EventStore::TABLE.'.aggregate_version',
                EventStore::TABLE.'.schema_version',
                EventStore::TABLE.'.correlation_id',
                EventStore::TABLE.'.recorded_at',
                EventStore::TABLE.'.payload',
                EventStore::TABLE.'.metadata',
            ])
            ->where(EventStore::TABLE.'.aggregate_type', DocumentBody::TYPE)
            ->where(EventStore::TABLE.'.event_type', DocumentBodyApplied::class)
            ->where(function ($query): void {
                $query
                    ->whereRaw("coalesce(payload->>'snapshot_url', payload->>'snapshotUrl', '') LIKE ?", [self::INLINE_PREFIX.'%'])
                    ->orWhereRaw("coalesce(payload->>'yjsUpdateBlob', '') <> ''");
            })
            ->where(EventStore::TABLE.'.append_order', '>', $cursor)
            ->orderBy(EventStore::TABLE.'.append_order')
            ->limit($chunk);

        if ($aggregateId !== '') {
            $query->where(EventStore::TABLE.'.aggregate_id', $aggregateId);
        }

        return $query;
    }

    /**
     * @param  object{event_id:mixed,append_order:mixed,aggregate_id:mixed,aggregate_version:mixed,schema_version:mixed,correlation_id:mixed,recorded_at:mixed,payload:mixed,metadata:mixed}  $row
     * @return array<string, mixed>
     */
    private function processRow(
        YDocBlobStore $blobStore,
        DocumentBodyBackfillProjectionRepairCoordinator $projectionRepairCoordinator,
        object $row,
        bool $dryRun,
        string $timestamp,
        string $reportId,
        array $finalProjectionRows,
    ): array {
        $payload = $this->decodeJsonObject($row->payload);
        $metadata = $this->decodeJsonObject($row->metadata);
        $eventId = (string) $row->event_id;
        $aggregateId = (string) $row->aggregate_id;
        $base = [
            'event_id' => $eventId,
            'append_order' => (int) $row->append_order,
            'aggregate_id' => $aggregateId,
            'schema_version' => (int) $row->schema_version,
        ];

        try {
            $snapshotContents = $this->extractSnapshotContents($payload);
            $locale = $this->normalizeLocale($metadata, $payload);
        } catch (\Throwable $exception) {
            return [
                ...$base,
                'status' => 'failed',
                'reason' => $exception->getMessage(),
            ];
        }

        if ($dryRun) {
            return [
                ...$base,
                'status' => 'would_backfill',
                'locale' => $locale,
                'source' => $this->payloadSource($payload),
                'size_bytes' => strlen($snapshotContents),
                'checksum' => hash('sha256', $snapshotContents),
            ];
        }

        try {
            $descriptor = $blobStore->persistBackfilledAggregateSnapshot($aggregateId, $eventId, $snapshotContents);
        } catch (\Throwable $exception) {
            return [
                ...$base,
                'status' => 'failed',
                'reason' => $exception->getMessage(),
            ];
        }

        $rewrittenPayload = [
            'snapshot_url' => $descriptor->snapshotUrl,
            'size_bytes' => $descriptor->sizeBytes,
            'checksum' => $descriptor->checksum,
        ];
        $rewrittenMetadata = $metadata;
        $rewrittenMetadata['body_locale'] = $locale;
        $rewrittenMetadata[self::BACKFILL_METADATA_KEY] = [
            'report_id' => $reportId,
            'source' => $this->payloadSource($payload),
            'backfilled_at' => $timestamp,
            'snapshot_url' => $descriptor->snapshotUrl,
            'size_bytes' => $descriptor->sizeBytes,
            'checksum' => $descriptor->checksum,
        ];
        $aggregateVersion = (int) $row->aggregate_version;
        $recordedAt = $row->recorded_at;
        $projectionRepair = $this->projectionRepairFor(
            $row,
            $metadata,
            $locale,
            $descriptor->snapshotUrl,
            $descriptor->sizeBytes,
            $descriptor->checksum,
            $finalProjectionRows,
        );

        try {
            DB::transaction(function () use (
                $rewrittenPayload,
                $rewrittenMetadata,
                $eventId,
                $projectionRepair,
                $projectionRepairCoordinator,
                $row,
            ): void {
                $updated = DB::affectingStatement(
                    sprintf('UPDATE %s SET payload = ?, metadata = ? WHERE event_id = ?', EventStore::TABLE),
                    [
                        json_encode($rewrittenPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        json_encode($rewrittenMetadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        $eventId,
                    ],
                );

                if ($updated !== 1) {
                    throw new \RuntimeException('Backfill row update affected an unexpected number of photon_events rows.');
                }

                if ($projectionRepair !== null) {
                    $projectionRepairCoordinator->repairIfStillCurrent(
                        $projectionRepair,
                        (int) $row->append_order,
                    );
                }
            });
        } catch (\Throwable $exception) {
            $blobStore->delete($descriptor);

            return [
                ...$base,
                'status' => 'failed',
                'reason' => $this->rewriteFailureReason($projectionRepair !== null, $exception),
            ];
        }

        return [
            ...$base,
            'status' => 'backfilled',
            'locale' => $locale,
            'snapshot_url' => $descriptor->snapshotUrl,
            'size_bytes' => $descriptor->sizeBytes,
            'checksum' => $descriptor->checksum,
        ];
    }

    private function rewriteFailureReason(bool $attemptedProjectionRepair, \Throwable $exception): string
    {
        $message = $exception->getMessage();

        if (str_starts_with($message, 'Backfill row update')) {
            return $message;
        }

        if ($attemptedProjectionRepair) {
            return 'Projection repair failed: '.$message;
        }

        return 'Backfill row update failed: '.$message;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $payload
     */
    private function normalizeLocale(array $metadata, array $payload): string
    {
        $locale = trim(strtolower((string) ($metadata['body_locale'] ?? $payload['locale'] ?? 'en')));

        return $locale === '' ? 'en' : $locale;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function payloadSource(array $payload): string
    {
        return $this->isInlineReferencePayload($payload) ? 'inline_snapshot_url' : 'yjs_update_blob';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractSnapshotContents(array $payload): string
    {
        if ($this->isInlineReferencePayload($payload)) {
            $snapshotUrl = (string) ($payload['snapshot_url'] ?? $payload['snapshotUrl'] ?? '');
            $encoded = substr($snapshotUrl, strlen(self::INLINE_PREFIX));
            $decoded = base64_decode($encoded, true);

            if (! is_string($decoded)) {
                throw new \RuntimeException('Inline snapshot_url is not valid base64.');
            }

            return $decoded;
        }

        $legacyBlob = $payload['yjsUpdateBlob'] ?? null;

        if (! is_string($legacyBlob) || trim($legacyBlob) === '') {
            throw new \RuntimeException('Legacy DocumentBodyApplied payload does not contain an inline snapshot blob.');
        }

        return $legacyBlob;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isInlineReferencePayload(array $payload): bool
    {
        $snapshotUrl = $payload['snapshot_url'] ?? $payload['snapshotUrl'] ?? null;

        return is_string($snapshotUrl) && str_starts_with($snapshotUrl, self::INLINE_PREFIX);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{summary_path:string,rows_path:string}
     */
    private function initializeReportFiles(string $reportId): array
    {
        $directory = storage_path(self::REPORT_DIRECTORY);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Unable to create document body backfill report directory.');
        }

        return [
            'summary_path' => $directory.'/document-body-backfill-'.$reportId.'.json',
            'rows_path' => $directory.'/document-body-backfill-'.$reportId.'.ndjson',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function appendReportRow(string $path, array $row): void
    {
        $written = file_put_contents(
            $path,
            json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL,
            FILE_APPEND,
        );

        if ($written === false) {
            throw new \RuntimeException('Unable to append to the document body backfill rows report.');
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeSummaryReport(string $path, array $report): string
    {
        $written = file_put_contents(
            $path,
            json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        if ($written === false) {
            throw new \RuntimeException('Unable to write document body backfill summary report.');
        }

        return $path;
    }

    private function normalizeRecordedAt(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            return new DateTimeImmutable($value);
        }

        return now()->toDateTimeImmutable();
    }

    /**
     * @return array<string, int>
     */
    private function finalProjectionRowsForBatch(iterable $batch): array
    {
        $pairs = $this->projectionPairsForBatch($batch);

        if ($pairs === []) {
            return [];
        }

        $unresolvedPairs = array_values(array_filter(
            $pairs,
            fn (array $pair): bool => ! array_key_exists($pair['aggregate_id'].':'.$pair['locale'], $this->finalProjectionRowsCache),
        ));

        if ($unresolvedPairs !== []) {
            $this->cacheFinalProjectionRows($unresolvedPairs);
        }

        $finalRows = [];

        foreach ($pairs as $pair) {
            $key = $pair['aggregate_id'].':'.$pair['locale'];

            if (! array_key_exists($key, $this->finalProjectionRowsCache)) {
                continue;
            }

            $finalRows[$key] = $this->finalProjectionRowsCache[$key];
        }

        return $finalRows;
    }

    /**
     * @param  list<array{aggregate_id:string,locale:string}>  $pairs
     */
    private function cacheFinalProjectionRows(array $pairs): void
    {
        if ($pairs === []) {
            return;
        }

        $query = DB::table(EventStore::TABLE)
            ->selectRaw(
                EventStore::TABLE.".aggregate_id as aggregate_id, {$this->localeSqlExpression()} as locale, MAX(".
                EventStore::TABLE.'.append_order) as max_append_order'
            )
            ->where(EventStore::TABLE.'.aggregate_type', DocumentBody::TYPE)
            ->where(EventStore::TABLE.'.event_type', DocumentBodyApplied::class);

        $query->where(function ($query) use ($pairs): void {
            foreach ($pairs as $pair) {
                $query->orWhere(function ($query) use ($pair): void {
                    $query
                        ->where(EventStore::TABLE.'.aggregate_id', $pair['aggregate_id'])
                        ->whereRaw("{$this->localeSqlExpression()} = ?", [$pair['locale']]);
                });
            }
        });

        $rows = $query
            ->groupByRaw(EventStore::TABLE.".aggregate_id, {$this->localeSqlExpression()}")
            ->get();

        foreach ($rows as $row) {
            $aggregateKey = trim((string) ($row->aggregate_id ?? ''));
            $locale = trim(strtolower((string) ($row->locale ?? '')));

            if ($aggregateKey === '' || $locale === '' || ! is_numeric($row->max_append_order ?? null)) {
                continue;
            }

            $this->finalProjectionRowsCache[$aggregateKey.':'.$locale] = (int) $row->max_append_order;
        }
    }

    /**
     * @param  iterable<object{aggregate_id:mixed,payload:mixed,metadata:mixed}>  $batch
     * @return list<array{aggregate_id:string,locale:string}>
     */
    private function projectionPairsForBatch(iterable $batch): array
    {
        $pairs = [];

        foreach ($batch as $row) {
            $aggregateId = trim((string) ($row->aggregate_id ?? ''));

            if ($aggregateId === '') {
                continue;
            }

            $metadata = $this->decodeJsonObject($row->metadata ?? null);
            $payload = $this->decodeJsonObject($row->payload ?? null);
            $locale = $this->normalizeLocale($metadata, $payload);
            $pairs[$aggregateId.':'.$locale] = [
                'aggregate_id' => $aggregateId,
                'locale' => $locale,
            ];
        }

        return array_values($pairs);
    }

    private function localeSqlExpression(): string
    {
        return "lower(coalesce(nullif(metadata->>'body_locale', ''), nullif(payload->>'locale', ''), 'en'))";
    }

    /**
     * @param  object{event_id:mixed,append_order:mixed,aggregate_id:mixed,aggregate_version:mixed,correlation_id:mixed,recorded_at:mixed}  $row
     * @param  array<string, mixed>  $metadata
     * @param  array<string, int>  $finalProjectionRows
     */
    private function projectionRepairFor(
        object $row,
        array $metadata,
        string $locale,
        string $snapshotUrl,
        int $sizeBytes,
        string $checksum,
        array $finalProjectionRows,
    ): ?DocumentBodyBackfillProjectionRepair {
        $key = ((string) $row->aggregate_id).':'.$locale;

        if (($finalProjectionRows[$key] ?? null) !== (int) $row->append_order) {
            return null;
        }

        return new DocumentBodyBackfillProjectionRepair(
            aggregateId: (string) $row->aggregate_id,
            aggregateVersion: (int) $row->aggregate_version,
            locale: $locale,
            eventId: (string) $row->event_id,
            snapshotUrl: $snapshotUrl,
            sizeBytes: $sizeBytes,
            checksum: $checksum,
            recordedAt: $this->normalizeRecordedAt($row->recorded_at),
            correlationId: is_string($row->correlation_id ?? null)
                ? (string) $row->correlation_id
                : null,
            isLegacy: EventMetadata::legacyFlagFromValue($metadata['is_legacy'] ?? false),
        );
    }
}
