<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\VersionedState\Rebuild\RebuildReplayRunner;

final class ReplayCommand extends Command
{
    protected $signature = 'photon:replay
        {type : Registered rebuild projection type.}
        {--target= : Target projection version, for example v2.}
        {--dry-run : Validate the definition and target without creating durable rebuild state.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Prepare and backfill a versioned-state rebuild target.';

    public function handle(
        RebuildReplayRunner $runner,
    ): int {
        $type = trim((string) $this->argument('type'));
        $target = trim((string) $this->option('target'));
        $json = (bool) $this->option('json');
        $dryRun = (bool) $this->option('dry-run');

        if ($target === '') {
            return $this->renderFailure('The --target option is required.', $json);
        }

        try {
            return $this->renderSuccess(
                $dryRun ? $runner->preview($type, $target) : $runner->start($type, $target),
                $json,
            );
        } catch (\Throwable $exception) {
            return $this->renderFailure($exception->getMessage(), $json);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderSuccess(array $payload, bool $json): int
    {
        if ($json) {
            $this->line((string) json_encode([
                'status' => 'completed',
                ...$payload,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info(sprintf(
                'Replay prepared for [%s] targeting [%s].',
                $payload['type'] ?? 'unknown',
                $payload['target'] ?? 'unknown',
            ));

            if (isset($payload['operationId'])) {
                $this->line('Operation ID: '.$payload['operationId']);
            }
        }

        return self::SUCCESS;
    }

    private function renderFailure(string $message, bool $json): int
    {
        if ($json) {
            $this->line((string) json_encode([
                'status' => 'failed',
                'error' => $message,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
