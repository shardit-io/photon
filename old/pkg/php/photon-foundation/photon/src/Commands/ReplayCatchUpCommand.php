<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;

final class ReplayCatchUpCommand extends Command
{
    protected $signature = 'photon:replay:catch-up
        {operation : Rebuild operation id returned by photon:replay.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Resume catch-up for an existing rebuild operation.';

    public function handle(
        RebuildRegistry $registry,
        OperationalGuards $guards,
        Metrics $metrics,
    ): int {
        $operationId = trim((string) $this->argument('operation'));
        $json = (bool) $this->option('json');
        $leaseOwner = null;
        $leaseAcquired = false;
        $successPayload = [];
        $failure = null;
        $cleanupFailure = null;

        try {
            $state = $guards->find($operationId);
            $definition = $registry->for($state['projection_type']);

            if ($definition === null) {
                throw new \LogicException(sprintf(
                    'No rebuild definition is registered for [%s].',
                    $state['projection_type'],
                ));
            }

            $startedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $leaseOwner = 'photon:replay:catch-up:'.Str::uuid7();
            $state = $guards->acquireThrottleLease($operationId, $leaseOwner);
            $leaseAcquired = true;
            $iterations = 0;

            while (true) {
                $iterations++;
                $result = $definition->catchUp(
                    $state['target'],
                    $state['applied_append_order'],
                );

                $state = $guards->recordBatch(
                    $operationId,
                    $result->caughtUp ? OperationalGuards::PHASE_CAUGHT_UP : OperationalGuards::PHASE_CATCH_UP,
                    $result,
                    $startedAt,
                );

                $this->emitLagMetric($metrics, $state);

                if ($result->caughtUp) {
                    break;
                }

                if ($iterations > 1000) {
                    throw new \LogicException('Catch-up aborted after 1000 iterations to avoid an unbounded loop.');
                }
            }

            $successPayload = [
                'operationId' => $operationId,
                'phase' => $state['phase'],
                'latestLagMs' => $state['latest_lag_ms'],
                'appliedAppendOrder' => $state['applied_append_order'],
                'iterations' => $iterations,
            ];
        } catch (\Throwable $exception) {
            $failure = $exception;
        } finally {
            if ($leaseAcquired && is_string($leaseOwner)) {
                try {
                    $guards->releaseThrottleLeaseIfOwned($operationId, $leaseOwner);
                } catch (\Throwable $exception) {
                    $cleanupFailure = $exception;
                }
            }
        }

        if ($cleanupFailure !== null && $failure !== null) {
            return $this->renderFailure(sprintf(
                '%s Lease cleanup also failed: %s',
                $failure->getMessage(),
                $cleanupFailure->getMessage(),
            ), $json);
        }

        if ($cleanupFailure !== null) {
            return $this->renderFailure($cleanupFailure->getMessage(), $json);
        }

        if ($failure !== null) {
            return $this->renderFailure($failure->getMessage(), $json);
        }

        return $this->renderSuccess($successPayload, $json);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function emitLagMetric(Metrics $metrics, array $state): void
    {
        if (! is_int($state['latest_lag_ms'])) {
            return;
        }

        $metrics->gauge(MetricNames::PROJECTION_LAG, $state['latest_lag_ms'] / 1000, [
            'projection_type' => $state['projection_type'],
            'rebuild_operation_id' => $state['rebuild_operation_id'],
            'target' => $state['target'],
            'phase' => $state['phase'],
        ]);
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
                'Catch-up finished for rebuild [%s] after %d iteration(s).',
                $payload['operationId'],
                $payload['iterations'],
            ));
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
