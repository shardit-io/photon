<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\Reversibility;
use LogicException;
use Symfony\Component\Console\Input\InputOption;

abstract class LegacyImporter extends Command
{
    use InteractsWithStructuredConsoleOutput;

    private const FAILURE_SAMPLE_LIMIT = 5;

    private ?LegacyImportIdentity $runtimeIdentity = null;

    private ?DateTimeImmutable $runtimeImportedAt = null;

    final protected function configure(): void
    {
        parent::configure();

        if (! $this->getDefinition()->hasOption('batch')) {
            $this->addOption(
                'batch',
                null,
                InputOption::VALUE_REQUIRED,
                'Override the source batch size for this import run.',
            );
        }

        if (! $this->getDefinition()->hasOption('json')) {
            $this->addOption(
                'json',
                null,
                InputOption::VALUE_NONE,
                'Emit structured JSON output.',
            );
        }
    }

    final public function handle(
        EventStore $events,
        LegacyImportIdentity $identity,
        CausationContext $causation,
    ): int {
        $preHandled = $this->beforeHandleImport($events, $identity, $causation);

        if ($preHandled !== null) {
            return $preHandled;
        }

        $definition = $this->definition();
        $source = $definition->sourceOrFail();
        $batchSize = $this->resolvedBatchSize($definition);
        $progressEvery = max(1, $definition->progressEveryValue());
        $json = (bool) $this->option('json');
        $operationId = (string) Str::uuid7();
        $counts = [
            'processed' => 0,
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];
        $detail = [
            'source' => $source->describe(),
            'batchSize' => $batchSize,
            'failureSamples' => [],
        ];
        $status = 'completed';
        $error = null;
        $lastProgressProcessed = 0;
        $operationEvent = null;
        $this->runtimeIdentity = $identity;
        $this->runtimeImportedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        try {
            $causation->withCorrelation((string) Str::uuid7(), function () use (
                $events,
                $causation,
                $definition,
                $source,
                $batchSize,
                $progressEvery,
                $operationId,
                $identity,
                &$counts,
                &$detail,
                &$status,
                &$error,
                &$lastProgressProcessed,
                &$operationEvent,
            ): void {
                $start = Operation::start(
                    kind: $definition->operationKind(),
                    parameters: $this->operationParameters($source, $batchSize),
                    reversibility: Reversibility::Irreversible,
                    actor: $this->importActor(),
                );
                $this->appendOperationEvent(
                    $events,
                    $causation,
                    $operationId,
                    $start,
                    0,
                );
                $operationEvent = Operation::reconstitute([$start]);

                try {
                    foreach ($this->importWorkItems($source, $batchSize) as $item) {
                        if (array_key_exists('batch', $item)) {
                            $batch = $item['batch'];
                            $this->beforeBatch($batch);

                            foreach ($batch as $row) {
                                $counts['processed']++;
                                $sampleIdentity = null;
                                $append = null;
                                $skippedIdentity = $this->skipRow($row);

                                if ($skippedIdentity !== null) {
                                    $counts['skipped']++;
                                    $detail['lastProcessedIdentity'] = $skippedIdentity->toArray();
                                } else {
                                    try {
                                        $append = $this->mapRow($row);
                                        $sampleIdentity = $append->identity;
                                        $this->assertAppendPlan($append, $identity);
                                        $detail['lastProcessedIdentity'] = $append->identity->toArray();
                                        $this->beforeAppend($append);
                                        $result = $this->appendLegacyEvent(
                                            $events,
                                            $causation,
                                            $operationId,
                                            $append,
                                        );
                                        $counts[$result]++;
                                        $this->afterAppend($row, $append, $result);
                                    } catch (\Throwable $exception) {
                                        $counts['failed']++;
                                        $this->recordFailureSample(
                                            $detail,
                                            $counts['processed'],
                                            $sampleIdentity,
                                            $exception,
                                        );
                                        $this->afterRowFailure($row, $append, $exception);

                                        if ($this->shouldAbortOnRowFailure($row, $append, $exception)) {
                                            throw $exception;
                                        }
                                    }
                                }

                                if ($this->shouldRecordProgress($counts['processed'], $progressEvery)) {
                                    $detail = $this->enrichProgressDetail($detail, $counts);
                                    $this->recordProgressSnapshot(
                                        $events,
                                        $causation,
                                        $operationId,
                                        $operationEvent,
                                        $counts,
                                        $detail,
                                    );
                                    $lastProgressProcessed = $counts['processed'];
                                }
                            }

                            continue;
                        }

                        $row = $item['fatalRow'];
                        $exception = $item['exception'];
                        $counts['processed']++;
                        $counts['failed']++;
                        $this->recordFailureSample(
                            $detail,
                            $counts['processed'],
                            null,
                            $exception,
                        );
                        $this->afterRowFailure($row, null, $exception);

                        if ($this->shouldRecordProgress($counts['processed'], $progressEvery)) {
                            $detail = $this->enrichProgressDetail($detail, $counts);
                            $this->recordProgressSnapshot(
                                $events,
                                $causation,
                                $operationId,
                                $operationEvent,
                                $counts,
                                $detail,
                            );
                            $lastProgressProcessed = $counts['processed'];
                        }

                        if ($this->shouldAbortOnRowFailure($row, null, $exception)) {
                            throw $exception;
                        }
                    }
                } catch (\Throwable $exception) {
                    $status = 'failed';
                    $error = $exception->getMessage();
                    $detail['sourceError'] = $this->sanitizedFailureDetails($exception, $source);
                }

                if ($counts['processed'] !== $lastProgressProcessed || $counts['processed'] === 0) {
                    $detail = $this->enrichProgressDetail($detail, $counts);
                    $this->recordProgressSnapshot(
                        $events,
                        $causation,
                        $operationId,
                        $operationEvent,
                        $counts,
                        $detail,
                    );
                }

                if ($error !== null) {
                    $this->appendOperationEvent(
                        $events,
                        $causation,
                        $operationId,
                        $operationEvent->fail(
                            sprintf(
                                'Legacy import source failed after %d processed row%s.',
                                $counts['processed'],
                                $counts['processed'] === 1 ? '' : 's',
                            ),
                            $detail,
                        ),
                        $operationEvent->version(),
                    );

                    return;
                }

                if ($counts['failed'] > 0) {
                    $status = 'failed';

                    $this->appendOperationEvent(
                        $events,
                        $causation,
                        $operationId,
                        $operationEvent->fail(
                            sprintf(
                                'Legacy import finished with %d failed row%s.',
                                $counts['failed'],
                                $counts['failed'] === 1 ? '' : 's',
                            ),
                            $detail,
                        ),
                        $operationEvent->version(),
                    );

                    return;
                }

                $this->appendOperationEvent(
                    $events,
                    $causation,
                    $operationId,
                    $operationEvent->complete(),
                    $operationEvent->version(),
                );
            });
        } finally {
            $this->runtimeIdentity = null;
            $this->runtimeImportedAt = null;
        }

        $detail = $this->enrichProgressDetail($detail, $counts);

        $payload = [
            'operationId' => $operationId,
            'importer' => $this->importerName(),
            'status' => $status,
            'counts' => $counts,
            'progressDetail' => $detail,
        ];

        if ($error !== null) {
            $payload['error'] = $error;
        }

        $payload = $this->finalizePayload($payload, $counts, $detail);

        if ($status === 'failed') {
            if ($json) {
                $this->line($this->prettyJson($payload));
            } else {
                $this->error(sprintf(
                    'Legacy import failed. Imported: %d. Skipped: %d. Failed: %d.',
                    $counts['imported'],
                    $counts['skipped'],
                    $counts['failed'],
                ));

                if ($error !== null) {
                    $this->line($error);
                }
            }

            return self::FAILURE;
        }

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function () use ($payload, $operationId, $counts): void {
                $this->renderSuccessfulImport($payload, $operationId, $counts);
            },
        );
    }

    abstract protected function definition(): LegacyImportDefinition;

    /**
     * @param  array<string, mixed>  $row
     */
    abstract protected function mapRow(array $row): LegacyImportAppend;

    protected function importerName(): string
    {
        return $this->getName() ?? static::class;
    }

    protected function beforeHandleImport(
        EventStore $events,
        LegacyImportIdentity $identity,
        CausationContext $causation,
    ): ?int {
        return null;
    }

    protected function importActor(): string
    {
        return 'migration:'.$this->importerName();
    }

    protected function eventIdFor(LegacyRecordIdentity $identity): string
    {
        return $this->legacyImportIdentity()->eventIdFor($identity);
    }

    protected function legacyMetadata(LegacyRecordIdentity $identity): EventMetadata
    {
        return new EventMetadata(
            legacySource: $identity->legacySource,
            importedAt: $this->currentImportedAt(),
            originalRecordId: $identity->legacyRecordId,
            isLegacy: true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function operationParameters(LegacyImportSource $source, int $batchSize): array
    {
        return [
            'importer' => static::class,
            'source' => $source->describe(),
            'batch_size' => $batchSize,
        ];
    }

    protected function beforeAppend(LegacyImportAppend $append): void
    {
        // Extension seam for complex importers and race-condition tests.
    }

    protected function failFastSourceValidation(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function validateSourceRow(array $row): void
    {
        // Extension seam for importers that must reject malformed source rows
        // before batch-wide duplicate lookups or tail materialization.
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    protected function beforeBatch(array $batch): void
    {
        // Extension seam for batch-aware importers.
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function skipRow(array $row): ?LegacyRecordIdentity
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  'imported'|'skipped'  $result
     */
    protected function afterAppend(array $row, LegacyImportAppend $append, string $result): void
    {
        // Extension seam for importers that need post-append side effects.
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function afterRowFailure(array $row, ?LegacyImportAppend $append, \Throwable $exception): void
    {
        // Extension seam for importers that need failure-aware bookkeeping.
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function shouldAbortOnRowFailure(array $row, ?LegacyImportAppend $append, \Throwable $exception): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $detail
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    protected function enrichProgressDetail(array $detail, array $counts): array
    {
        return $detail;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, int>  $counts
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    protected function finalizePayload(array $payload, array $counts, array $detail): array
    {
        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, int>  $counts
     */
    protected function renderSuccessfulImport(array $payload, string $operationId, array $counts): void
    {
        $this->info(sprintf(
            'Legacy import completed. Imported: %d. Skipped: %d. Failed: %d.',
            $counts['imported'],
            $counts['skipped'],
            $counts['failed'],
        ));
        $this->line('Operation ID: '.$operationId);
    }

    private function resolvedBatchSize(LegacyImportDefinition $definition): int
    {
        $override = $this->option('batch');

        if ($override === null || $override === '') {
            return $definition->batchSizeValue();
        }

        if (! is_numeric($override) || (int) $override < 1) {
            throw new LogicException('The --batch option must be a positive integer.');
        }

        return (int) $override;
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function rowsFromSource(LegacyImportSource $source): iterable
    {
        return match ($source->type()) {
            'eloquent' => $this->rowsFromCursor($source->query()->cursor()),
            'sql' => $this->rowsFromCursor(
                DB::connection($source->connection())->cursor($source->sqlStatement(), $source->bindings()),
            ),
            'csv' => $this->rowsFromCsv($source),
            default => throw new LogicException(sprintf(
                'Unsupported legacy import source type [%s].',
                $source->type(),
            )),
        };
    }

    /**
     * @param  iterable<mixed>  $rows
     * @return iterable<array<string, mixed>>
     */
    private function rowsFromCursor(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            yield $this->normalizeRow($row);
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function rowsFromCsv(LegacyImportSource $source): iterable
    {
        $path = $source->path();

        if (trim($path) === '') {
            throw new LogicException('CSV imports require a non-empty path.');
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new LogicException(sprintf('CSV source [%s] is not readable.', $path));
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new LogicException(sprintf('Failed to open CSV source [%s].', $path));
        }

        try {
            $rowNumber = 0;
            $headers = null;
            $providedHeaders = $source->headers();

            while (($columns = fgetcsv($handle, 0, $source->delimiter(), $source->enclosure(), $source->escape())) !== false) {
                $rowNumber++;

                if ($columns === [null] || $this->rowIsEmpty($columns)) {
                    continue;
                }

                $columns = array_map(
                    static fn ($value): string => is_string($value) ? $value : (string) $value,
                    $columns,
                );

                if ($headers === null) {
                    if ($providedHeaders !== null) {
                        $headers = $this->normalizeHeaders($providedHeaders, $path);

                        if ($this->headerRowMatches($headers, $columns)) {
                            continue;
                        }
                    } else {
                        $headers = $this->normalizeHeaders($columns, $path);

                        continue;
                    }
                }

                if (count($columns) !== count($headers)) {
                    throw new LogicException(sprintf(
                        'CSV source [%s] row %d has %d column%s, expected %d.',
                        $path,
                        $rowNumber,
                        count($columns),
                        count($columns) === 1 ? '' : 's',
                        count($headers),
                    ));
                }

                yield array_combine($headers, $columns);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     * @return iterable<list<array<string, mixed>>>
     */
    private function batchedRows(iterable $rows, int $batchSize): iterable
    {
        $batch = [];

        foreach ($rows as $row) {
            $batch[] = $row;

            if (count($batch) === $batchSize) {
                yield $batch;
                $batch = [];
            }
        }

        if ($batch !== []) {
            yield $batch;
        }
    }

    /**
     * @return iterable<
     *     array{batch:list<array<string, mixed>>}
     *     |array{fatalRow:array<string, mixed>, exception:\Throwable}
     * >
     */
    private function importWorkItems(LegacyImportSource $source, int $batchSize): iterable
    {
        $rows = $this->rowsFromSource($source);

        if (! $this->failFastSourceValidation()) {
            foreach ($this->batchedRows($rows, $batchSize) as $batch) {
                yield ['batch' => $batch];
            }

            return;
        }

        yield from $this->failFastWorkItems($rows, $batchSize);
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     * @return iterable<
     *     array{batch:list<array<string, mixed>>}
     *     |array{fatalRow:array<string, mixed>, exception:\Throwable}
     * >
     */
    private function failFastWorkItems(iterable $rows, int $batchSize): iterable
    {
        $batch = [];

        foreach ($rows as $row) {
            try {
                $this->validateSourceRow($row);
            } catch (\Throwable $exception) {
                if ($batch !== []) {
                    yield ['batch' => $batch];
                }

                yield [
                    'fatalRow' => $row,
                    'exception' => $exception,
                ];

                return;
            }

            $batch[] = $row;

            if (count($batch) === $batchSize) {
                yield ['batch' => $batch];
                $batch = [];
            }
        }

        if ($batch !== []) {
            yield ['batch' => $batch];
        }
    }

    /**
     * @return 'imported'|'skipped'
     */
    protected function appendLegacyEvent(
        EventStore $events,
        CausationContext $causation,
        string $operationId,
        LegacyImportAppend $append,
    ): string {
        try {
            $causation->withCommand(
                (string) Str::uuid7(),
                function () use ($events, $operationId, $append): void {
                    $events->append(
                        $append->event,
                        $append->aggregateType,
                        $append->aggregateId,
                        $append->expectedAggregateVersion,
                        new AppendContext(
                            operationId: $operationId,
                            effectiveAt: $append->effectiveAt,
                            recordedAt: $append->recordedAt,
                        ),
                    );
                },
                actor: $this->importActor(),
            );
        } catch (QueryException $exception) {
            if ($this->isDuplicateLegacyImport($append, $exception)) {
                return 'skipped';
            }

            throw $exception;
        }

        return 'imported';
    }

    protected function appendOperationEvent(
        EventStore $events,
        CausationContext $causation,
        string $operationId,
        Event $event,
        int $expectedAggregateVersion,
    ): void {
        $causation->withCommand(
            (string) Str::uuid7(),
            function () use ($events, $operationId, $event, $expectedAggregateVersion): void {
                $events->append(
                    $event,
                    Operation::TYPE,
                    $operationId,
                    $expectedAggregateVersion,
                    new AppendContext(operationId: $operationId),
                );
            },
            actor: $this->importActor(),
        );
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, mixed>  $detail
     */
    private function recordProgressSnapshot(
        EventStore $events,
        CausationContext $causation,
        string $operationId,
        Operation $operation,
        array $counts,
        array $detail,
    ): void {
        $progress = $operation->recordProgress($counts, $detail);
        $this->appendOperationEvent(
            $events,
            $causation,
            $operationId,
            $progress,
            $operation->version(),
        );
        $operation->apply($progress);
    }

    private function shouldRecordProgress(int $processed, int $progressEvery): bool
    {
        return $processed > 0 && ($processed % $progressEvery) === 0;
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function recordFailureSample(
        array &$detail,
        int $processed,
        ?LegacyRecordIdentity $identity,
        \Throwable $exception,
    ): void {
        $samples = $detail['failureSamples'] ?? [];

        if (! is_array($samples)) {
            $samples = [];
        }

        if (count($samples) < self::FAILURE_SAMPLE_LIMIT) {
            $sample = [
                'processed' => $processed,
                ...$this->sanitizedFailureDetails($exception),
            ];

            if ($identity !== null) {
                $sample['identity'] = $identity->toArray();
            }

            $samples[] = $sample;
        }

        $detail['failureSamples'] = $samples;
    }

    private function assertAppendPlan(LegacyImportAppend $append, LegacyImportIdentity $identity): void
    {
        $expectedEventIdentity = $append->resolvedEventIdentity();
        $expectedEventId = $identity->eventIdFor($expectedEventIdentity);

        if ($append->event->eventId !== $expectedEventId) {
            throw new LogicException(sprintf(
                'Legacy import row [%s:%s] produced event id [%s], expected [%s].',
                $append->identity->legacySource,
                $append->identity->legacyRecordId,
                $append->event->eventId,
                $expectedEventId,
            ));
        }

        if ($append->event->metadata->legacySource !== $append->identity->legacySource) {
            throw new LogicException(sprintf(
                'Legacy import row [%s:%s] metadata legacy_source mismatch.',
                $append->identity->legacySource,
                $append->identity->legacyRecordId,
            ));
        }

        if ($append->event->metadata->originalRecordId !== $append->identity->legacyRecordId) {
            throw new LogicException(sprintf(
                'Legacy import row [%s:%s] metadata original_record_id mismatch.',
                $append->identity->legacySource,
                $append->identity->legacyRecordId,
            ));
        }

        if (! $append->event->metadata->isLegacy) {
            throw new LogicException(sprintf(
                'Legacy import row [%s:%s] must mark the emitted event as legacy data.',
                $append->identity->legacySource,
                $append->identity->legacyRecordId,
            ));
        }

        if ($append->event->metadata->importedAt === null) {
            throw new LogicException(sprintf(
                'Legacy import row [%s:%s] must include imported_at metadata.',
                $append->identity->legacySource,
                $append->identity->legacyRecordId,
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeRow(mixed $row): array
    {
        if ($row instanceof Model) {
            return $this->normalizeArrayKeys($row->toArray());
        }

        if (is_array($row)) {
            return $this->normalizeArrayKeys($row);
        }

        if (is_object($row)) {
            return $this->normalizeArrayKeys(get_object_vars($row));
        }

        throw new LogicException(sprintf(
            'Legacy import rows must normalize to arrays; received [%s].',
            get_debug_type($row),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeArrayKeys(array $row): array
    {
        $normalized = [];

        foreach ($row as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $columns
     */
    private function headerRowMatches(array $headers, array $columns): bool
    {
        if (count($headers) !== count($columns)) {
            return false;
        }

        foreach ($headers as $index => $header) {
            if ($header !== trim($this->stripUtf8Bom($columns[$index]))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $headers
     * @return list<string>
     */
    private function normalizeHeaders(array $headers, string $path): array
    {
        $normalized = [];

        foreach ($headers as $index => $header) {
            $value = trim($index === 0 ? $this->stripUtf8Bom($header) : $header);

            if ($value === '') {
                throw new LogicException(sprintf(
                    'CSV source [%s] contains an empty header name.',
                    $path,
                ));
            }

            $normalized[] = $value;
        }

        if (count(array_unique($normalized)) !== count($normalized)) {
            throw new LogicException(sprintf(
                'CSV source [%s] contains duplicate header names.',
                $path,
            ));
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $columns
     */
    private function rowIsEmpty(array $columns): bool
    {
        foreach ($columns as $column) {
            if (trim((string) $column) !== '') {
                return false;
            }
        }

        return true;
    }

    private function stripUtf8Bom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }

    protected function legacyImportIdentity(): LegacyImportIdentity
    {
        return $this->runtimeIdentity
            ?? throw new LogicException('Legacy import identity is only available during command execution.');
    }

    protected function currentImportedAt(): DateTimeImmutable
    {
        return $this->runtimeImportedAt
            ?? throw new LogicException('Legacy import metadata is only available during command execution.');
    }

    protected function isDuplicateLegacyImport(LegacyImportAppend $append, QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        if (
            ! str_contains($message, 'event_id')
            && ! str_contains($message, 'photon_events_pkey')
        ) {
            return false;
        }

        return $this->legacyImportIdentity()->alreadyImported($append->resolvedEventIdentity());
    }

    /**
     * @return array{code:string,summary:string}
     */
    private function sanitizedFailureDetails(\Throwable $exception, ?LegacyImportSource $source = null): array
    {
        if ($source !== null && $source->type() === 'csv' && str_contains($exception->getMessage(), 'not readable')) {
            return [
                'code' => 'csv_source_unreadable',
                'summary' => 'CSV source is not readable.',
            ];
        }

        if ($source !== null && $source->type() === 'csv' && str_contains($exception->getMessage(), 'Failed to open CSV source')) {
            return [
                'code' => 'csv_source_open_failed',
                'summary' => 'CSV source could not be opened.',
            ];
        }

        if ($exception instanceof QueryException) {
            return [
                'code' => 'database_write_failed',
                'summary' => 'Database append failed.',
            ];
        }

        return [
            'code' => 'legacy_import_failed',
            'summary' => $exception->getMessage(),
        ];
    }
}
