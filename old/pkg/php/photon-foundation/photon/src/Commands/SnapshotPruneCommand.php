<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\VersionedState\SnapshotStore;

final class SnapshotPruneCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:snapshot:prune
        {--keep=30 : Keep invalidated snapshots for this many days before deletion.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Delete invalidated aggregate snapshots past the retention window.';

    public function handle(SnapshotStore $snapshots): int
    {
        $json = (bool) $this->option('json');
        $keepDays = (int) $this->option('keep');

        if ($keepDays < 1) {
            return $this->renderFailurePayload(
                $keepDays,
                'The --keep option must be a positive integer.',
                $json,
            );
        }

        try {
            $deleted = $snapshots->pruneInvalidated($keepDays);
        } catch (\Throwable $exception) {
            $this->logRedactedFailure(
                'snapshot_prune_failed',
                [
                    'command' => 'photon:snapshot:prune',
                    'keep_days' => $keepDays,
                ],
                $exception,
            );

            return $this->renderExecutionFailurePayload($keepDays, $json);
        }

        $payload = [
            'command' => 'photon:snapshot:prune',
            'keep_days' => $keepDays,
            'summary' => [
                'deleted' => $deleted,
            ],
            'errors' => [],
        ];

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function () use ($keepDays, $deleted): void {
                $this->info(sprintf(
                    'Snapshot prune finished: keep_days=%d deleted=%d',
                    $keepDays,
                    $deleted,
                ));
            },
        );
    }

    private function renderFailurePayload(int $keepDays, string $message, bool $json): int
    {
        $payload = [
            'command' => 'photon:snapshot:prune',
            'keep_days' => $keepDays,
            'summary' => [
                'deleted' => 0,
            ],
            'errors' => [$message],
        ];

        if ($json) {
            $this->line($this->prettyJson($payload));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }

    private function renderExecutionFailurePayload(int $keepDays, bool $json): int
    {
        $payload = [
            'command' => 'photon:snapshot:prune',
            'keep_days' => $keepDays,
            'summary' => [
                'deleted' => 0,
            ],
            'errors' => [[
                'code' => 'snapshot_prune_failed',
                'message' => 'Snapshot prune failed.',
            ]],
        ];

        return $this->renderStructuredSuccess(
            $payload,
            $json,
            function (): void {
                $this->error('Snapshot prune failed.');
            },
            self::FAILURE,
        );
    }
}
