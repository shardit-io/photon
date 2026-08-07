<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Rebuild\Events\RebuildTargetSwitched;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;

final class ReplaySwapCommand extends Command
{
    protected $signature = 'photon:replay:swap
        {operation : Rebuild operation id returned by photon:replay.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Atomically switch the live projection target for a rebuild.';

    public function handle(
        RebuildRegistry $registry,
        OperationalGuards $guards,
        EventStore $events,
        ConnectionInterface $db,
    ): int {
        $operationId = trim((string) $this->argument('operation'));
        $json = (bool) $this->option('json');

        try {
            $state = $guards->assertSwapAllowed($operationId);
            $definition = $registry->for($state['projection_type']);

            if ($definition === null) {
                throw new \LogicException(sprintf(
                    'No rebuild definition is registered for [%s].',
                    $state['projection_type'],
                ));
            }

            if ($definition->currentLiveTarget() !== $state['source_target']) {
                throw new \LogicException(sprintf(
                    'Swap refused because the current live target is [%s] instead of the expected source target [%s].',
                    $definition->currentLiveTarget(),
                    $state['source_target'],
                ));
            }

            $swapOperationId = (string) Str::uuid7();

            DB::connection($db->getName())->transaction(function () use ($operationId, $swapOperationId, $state, $definition, $guards, $events): void {
                $this->appendOperationEvent(
                    $events,
                    $swapOperationId,
                    Operation::start(
                        kind: 'rebuild.swap',
                        parameters: [
                            'rebuild_operation_id' => $operationId,
                            'projection_type' => $state['projection_type'],
                            'from_target' => $state['source_target'],
                            'to_target' => $state['target'],
                        ],
                        reversibility: Reversibility::StateOnly,
                        actor: 'System',
                        parentOperationId: $operationId,
                    ),
                    0,
                );

                $definition->swap($state['source_target'], $state['target']);

                $events->append(
                    new RebuildTargetSwitched(
                        projectionType: $state['projection_type'],
                        fromTarget: $state['source_target'],
                        toTarget: $state['target'],
                        switchedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    ),
                    OperationalGuards::LIVE_TARGET_AGGREGATE_TYPE,
                    OperationalGuards::liveTargetAggregateId($state['projection_type']),
                    null,
                    new AppendContext(operationId: $swapOperationId),
                );

                $this->appendOperationEvent(
                    $events,
                    $swapOperationId,
                    Operation::reconstitute($events->loadStream(Operation::TYPE, $swapOperationId))->complete(),
                    1,
                );

                $guards->markSwapped($operationId, $swapOperationId);
                $guards->releaseThrottleLease($operationId);
            });

            return $this->renderSuccess([
                'rebuildOperationId' => $operationId,
                'swapOperationId' => $swapOperationId,
                'projectionType' => $state['projection_type'],
                'liveTarget' => $state['target'],
            ], $json);
        } catch (\Throwable $exception) {
            return $this->renderFailure($exception->getMessage(), $json);
        }
    }

    private function appendOperationEvent(EventStore $events, string $operationId, Event $event, int $expectedVersion): void
    {
        $events->append(
            $event,
            Operation::TYPE,
            $operationId,
            $expectedVersion,
            new AppendContext(operationId: $operationId),
        );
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
                'Swap completed for rebuild [%s].',
                $payload['rebuildOperationId'],
            ));
            $this->line('Swap operation ID: '.$payload['swapOperationId']);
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
