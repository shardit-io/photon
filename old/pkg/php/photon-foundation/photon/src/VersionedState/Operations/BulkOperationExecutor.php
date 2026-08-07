<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use LogicException;

final class BulkOperationExecutor
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly ?OperationalGuards $guards = null,
    ) {}

    public function run(BulkOperationCommand $command, ?WorkflowContext $workflowContext = null): BulkOperationResult
    {
        $this->guards()->assertBulkOperationsAllowed();

        $operationId = (string) Str::uuid7();
        $rootContext = $this->rootContext($command, $workflowContext);
        $items = $this->materializeItems($command->items());
        $total = count($items);

        return WorkflowContext::scope($rootContext, function () use ($command, $operationId, $rootContext, $items, $total): BulkOperationResult {
            return $this->connection()->transaction(function () use ($command, $operationId, $rootContext, $items, $total): BulkOperationResult {
                $startEvent = Operation::start(
                    kind: $command->operationKind(),
                    parameters: $this->normalizeOperationParameters($command),
                    reversibility: $command->reversibility(),
                    actor: $rootContext->actor ?? throw new LogicException('Bulk operation root context requires a concrete actor.'),
                    parentOperationId: $rootContext->operationId,
                );
                $this->appendOperationEvent($operationId, $startEvent, 0);

                $operation = Operation::reconstitute([$startEvent]);
                $results = [];
                $processed = 0;
                $passed = 0;
                $failed = 0;

                foreach ($items as $item) {
                    $itemKey = $command->itemKey($item);
                    $subCommand = $command->commandForItem($item);

                    try {
                        DispatchCommand::run($subCommand, $this->nextCommandContext($rootContext, $operationId));

                        $results[] = new BulkOperationItemResult(
                            itemKey: $itemKey,
                            status: 'passed',
                            commandClass: $subCommand::class,
                        );
                        $passed++;
                    } catch (\Throwable $exception) {
                        $results[] = new BulkOperationItemResult(
                            itemKey: $itemKey,
                            status: 'failed',
                            commandClass: $subCommand::class,
                            errorMessage: $exception->getMessage(),
                        );
                        $failed++;
                    }

                    $processed++;

                    if ($this->shouldAppendProgress($processed, $total)) {
                        $progressEvent = $operation->recordProgress([
                            'processed' => $processed,
                            'total' => $total,
                            'passed' => $passed,
                            'failed' => $failed,
                        ]);
                        $this->appendOperationEvent($operationId, $progressEvent, $operation->version());
                        $operation->apply($progressEvent);
                    }
                }

                $terminalEvent = $failed === 0
                    ? $operation->complete()
                    : $operation->fail($this->summarizeFailures($failed));
                $this->appendOperationEvent($operationId, $terminalEvent, $operation->version());

                return new BulkOperationResult(
                    operationId: $operationId,
                    kind: $command->operationKind(),
                    reversibility: $command->reversibility(),
                    results: $results,
                );
            });
        });
    }

    /**
     * @return list<mixed>
     */
    private function materializeItems(iterable $items): array
    {
        $materialized = [];

        foreach ($items as $item) {
            $materialized[] = $item;
        }

        return $materialized;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeOperationParameters(BulkOperationCommand $command): array
    {
        $parameters = $command->operationParameters();
        unset($parameters['reversibility_context']);
        unset($parameters['authorization_document_keys']);

        $context = $command->reversibilityContext();
        $documentKeys = $this->normalizeDocumentKeys($command->operationAuthorizationDocumentKeys());

        if ($context !== []) {
            $parameters['reversibility_context'] = $context;
        }

        if ($documentKeys !== []) {
            $parameters['authorization_document_keys'] = $documentKeys;
        }

        return $parameters;
    }

    /**
     * @param  iterable<int, mixed>  $documentKeys
     * @return list<string>
     */
    private function normalizeDocumentKeys(iterable $documentKeys): array
    {
        $normalized = [];

        foreach ($documentKeys as $documentKey) {
            if (! is_string($documentKey) || trim($documentKey) === '') {
                continue;
            }

            $normalized[] = trim($documentKey);
        }

        return array_values(array_unique($normalized));
    }

    private function rootContext(BulkOperationCommand $command, ?WorkflowContext $workflowContext): WorkflowContext
    {
        $ambient = $workflowContext ?? WorkflowContext::current();
        $resolvedActor = $ambient?->actor ?? ActorFromAuth::resolve();

        if ($resolvedActor === null || $resolvedActor === 'System') {
            throw new LogicException(sprintf(
                'Bulk operation [%s] requires a concrete actor identity.',
                $command->operationKind(),
            ));
        }

        return new WorkflowContext(
            correlationId: $ambient?->correlationId ?? (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: $resolvedActor,
            operationId: $ambient?->operationId,
        );
    }

    private function nextCommandContext(WorkflowContext $baseContext, string $operationId): WorkflowContext
    {
        return new WorkflowContext(
            correlationId: $baseContext->correlationId,
            commandId: (string) Str::uuid7(),
            parentEventId: $baseContext->parentEventId,
            actor: $baseContext->actor,
            operationId: $operationId,
        );
    }

    private function appendOperationEvent(string $operationId, Event $event, int $expectedAggregateVersion): void
    {
        $this->events->append(
            $event,
            Operation::TYPE,
            $operationId,
            $expectedAggregateVersion,
            new AppendContext(operationId: $operationId),
        );
    }

    private function shouldAppendProgress(int $processed, int $total): bool
    {
        return $processed === $total || ($processed % 25) === 0;
    }

    private function summarizeFailures(int $failed): string
    {
        return sprintf(
            '%d item%s failed during bulk execution.',
            $failed,
            $failed === 1 ? '' : 's',
        );
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }

    private function guards(): OperationalGuards
    {
        return $this->guards ?? app(OperationalGuards::class);
    }
}
