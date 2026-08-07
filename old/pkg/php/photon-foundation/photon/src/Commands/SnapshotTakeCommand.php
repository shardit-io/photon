<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\SnapshotCandidateStore;
use Init\Photon\VersionedState\SnapshotCapable;
use Init\Photon\VersionedState\SnapshotMaterializer;

final class SnapshotTakeCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:snapshot:take
        {aggregateType : Aggregate type registered in Photon.}
        {--queued : Only process queued dirty aggregates instead of scanning the whole type.}
        {--limit=0 : Maximum aggregate ids to inspect; 0 scans the full selected source.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Materialize current snapshots for every aggregate id of a registered aggregate type.';

    public function handle(
        AggregateRegistry $aggregates,
        SnapshotMaterializer $materializer,
        SnapshotCandidateStore $candidates,
    ): int {
        $json = (bool) $this->option('json');
        $queued = (bool) $this->option('queued');
        $limit = max(0, (int) $this->option('limit'));
        $aggregateType = trim((string) $this->argument('aggregateType'));
        $aggregateClass = $aggregates->classFor($aggregateType);

        if ($aggregateClass === null) {
            return $this->renderFailurePayload(
                $aggregateType,
                'Unknown aggregate type.',
                $json,
            );
        }

        if (! is_subclass_of($aggregateClass, SnapshotCapable::class)) {
            return $this->renderFailurePayload(
                $aggregateType,
                'Aggregate type does not implement SnapshotCapable.',
                $json,
            );
        }

        $summary = [
            'inspected' => 0,
            'created' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];
        $failures = [];

        foreach ($this->aggregateIds($aggregateType, $candidates, $queued, $limit) as $aggregateId) {
            $summary['inspected']++;

            try {
                $result = $materializer->materialize($aggregateType, $aggregateId, $queued);

                if ($result->wasCreated()) {
                    $summary['created']++;

                    continue;
                }

                $summary['skipped']++;
            } catch (\Throwable $exception) {
                $this->logRedactedFailure(
                    'snapshot_materialization_failed',
                    [
                        'command' => 'photon:snapshot:take',
                        'aggregate_type' => $aggregateType,
                        'aggregate_id' => $aggregateId,
                    ],
                    $exception,
                );
                $summary['failed']++;
                $failures[] = [
                    'aggregate_id' => $aggregateId,
                    'code' => 'snapshot_materialization_failed',
                    'message' => 'Snapshot materialization failed.',
                ];
            }
        }

        $payload = [
            'command' => 'photon:snapshot:take',
            'aggregate_type' => $aggregateType,
            'summary' => $summary,
            'failures' => $failures,
        ];

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function () use ($aggregateType, $summary): void {
                $this->info(sprintf(
                    'Snapshot take finished for [%s]: inspected=%d created=%d skipped=%d failed=%d',
                    $aggregateType,
                    $summary['inspected'],
                    $summary['created'],
                    $summary['skipped'],
                    $summary['failed'],
                ));
            },
            $summary['failed'] === 0 ? self::SUCCESS : self::FAILURE,
        );
    }

    /**
     * @return iterable<string>
     */
    private function aggregateIds(
        string $aggregateType,
        SnapshotCandidateStore $candidates,
        bool $queued,
        int $limit,
    ): iterable {
        if ($queued) {
            yield from $candidates->aggregateIdsForType(
                $aggregateType,
                $limit > 0 ? $limit : null,
            );

            return;
        }

        $query = app('db')->connection()->table(EventStore::TABLE)
            ->select('aggregate_id')
            ->where('aggregate_type', $aggregateType)
            ->whereNull('release_id')
            ->distinct()
            ->orderBy('aggregate_id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        foreach ($query->cursor() as $row) {
            $aggregateId = trim((string) ($row->aggregate_id ?? ''));

            if ($aggregateId === '') {
                continue;
            }

            yield $aggregateId;
        }
    }

    private function renderFailurePayload(string $aggregateType, string $message, bool $json): int
    {
        $payload = [
            'command' => 'photon:snapshot:take',
            'aggregate_type' => $aggregateType,
            'summary' => [
                'inspected' => 0,
                'created' => 0,
                'skipped' => 0,
                'failed' => 0,
            ],
            'failures' => [
                ['message' => $message],
            ],
        ];

        if ($json) {
            $this->line($this->prettyJson($payload));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
