<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class ReplayRollbackCommand extends Command
{
    protected $signature = 'photon:replay:rollback
        {operation : Swap operation id returned by photon:replay:swap.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Rollback a rebuild swap using the existing operation-reverter safety checks.';

    public function handle(
        OperationReverter $reverter,
        OperationalGuards $guards,
    ): int {
        $operationId = trim((string) $this->argument('operation'));
        $json = (bool) $this->option('json');

        try {
            $operation = OperationView::query()->find($operationId);

            if (! $operation instanceof OperationView) {
                throw new \LogicException(sprintf(
                    'Swap operation [%s] was not found.',
                    $operationId,
                ));
            }

            if ($operation->kind !== 'rebuild.swap') {
                throw new \LogicException(sprintf(
                    'Replay rollback accepts only swap operations; [%s] is [%s].',
                    $operationId,
                    $operation->kind,
                ));
            }

            $childOperationId = $reverter->revert(
                $operationId,
                new WorkflowContext(
                    correlationId: (string) Str::uuid7(),
                    commandId: (string) Str::uuid7(),
                    actor: 'Cli:photon-replay|System',
                ),
            );
            $state = $guards->markRolledBackBySwapOperation($operationId);

            return $this->renderSuccess([
                'swapOperationId' => $operationId,
                'rollbackOperationId' => $childOperationId,
                'rebuildOperationId' => $state['rebuild_operation_id'],
                'phase' => $state['phase'],
            ], $json);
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
            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info(sprintf(
                'Rollback accepted for swap [%s].',
                $payload['swapOperationId'],
            ));
            $this->line('Rollback operation ID: '.$payload['rollbackOperationId']);
        }

        return self::SUCCESS;
    }

    private function renderFailure(string $message, bool $json): int
    {
        if ($json) {
            $this->line((string) json_encode([
                'error' => $message,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
