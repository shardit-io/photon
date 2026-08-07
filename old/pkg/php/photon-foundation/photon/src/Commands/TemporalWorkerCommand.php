<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\VersionedState\Temporal\HealthStatus;
use Init\Photon\VersionedState\Temporal\WorkflowClient;

/**
 * Boots the Photon Temporal worker (Roadrunner-driven in production) or
 * runs a connectivity health check against the configured Temporal frontend.
 *
 * --health-check-only delegates to WorkflowClient::healthcheck() and exits
 * non-zero on Unhealthy/Unconfigured so deploy/CI gates can verify the
 * cluster is reachable before starting workflow traffic.
 *
 * Without --health-check-only, the command performs an initial healthcheck,
 * attempts a bounded reconnect on Unhealthy, and then enters a Roadrunner
 * worker loop. The actual SDK loop is delegated to a registered worker
 * factory bound by the host application; this package only ships the
 * artisan entrypoint.
 */
final class TemporalWorkerCommand extends Command
{
    protected $signature = 'photon:temporal:worker
        {--queue=default : Temporal task queue this worker consumes from.}
        {--health-check-only : Probe the Temporal frontend and exit; do not start a worker loop.}';

    protected $description = 'Boot the Photon Temporal worker, or run a Temporal connectivity health check.';

    public function handle(WorkflowClient $client): int
    {
        $status = $client->healthcheck();

        if ((bool) $this->option('health-check-only')) {
            return $this->reportHealth($status);
        }

        if ($status === HealthStatus::Unconfigured) {
            $this->components->error(
                'Temporal is not configured (photon.versioned_state.temporal.address is empty). '
                .'Set the env vars or skip the worker.'
            );

            return self::FAILURE;
        }

        if ($status !== HealthStatus::Healthy) {
            $this->components->warn('Temporal frontend not healthy yet — attempting bounded reconnect.');
            try {
                $client->reconnect();
            } catch (\Throwable $e) {
                $this->components->error('Temporal reconnect failed: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $queue = (string) $this->option('queue');
        $this->components->info(sprintf('Photon Temporal worker booting on queue [%s].', $queue));

        $factory = $this->resolveWorkerFactory();
        if ($factory === null) {
            $this->components->error(
                'No Temporal worker factory is bound. Bind "photon.temporal.worker_factory" or provide '
                .'a Temporal driver that implements \Init\Photon\VersionedState\Temporal\TemporalWorkerDriver.'
            );

            return self::FAILURE;
        }

        try {
            ($factory)($queue);
        } catch (\Throwable $e) {
            $this->components->error('Temporal worker exited with error: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function reportHealth(HealthStatus $status): int
    {
        return match ($status) {
            HealthStatus::Healthy => tap(self::SUCCESS, fn () => $this->components->info('Temporal: healthy.')),
            HealthStatus::Unhealthy => tap(self::FAILURE, fn () => $this->components->error('Temporal: unhealthy.')),
            HealthStatus::Unconfigured => tap(self::FAILURE, fn () => $this->components->warn('Temporal: unconfigured.')),
        };
    }

    private function resolveWorkerFactory(): ?\Closure
    {
        $container = $this->getLaravel();
        if (! $container->bound('photon.temporal.worker_factory')) {
            return null;
        }

        $factory = $container->make('photon.temporal.worker_factory');

        return $factory instanceof \Closure ? $factory : null;
    }
}
