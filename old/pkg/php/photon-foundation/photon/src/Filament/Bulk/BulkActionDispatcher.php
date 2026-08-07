<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use LogicException;

final class BulkActionDispatcher
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly ?OperationReverter $reverter = null,
        private readonly ?OperationalGuards $guards = null,
    ) {}

    /**
     * @param  iterable<int, Model>  $records
     * @param  array<string, mixed>  $input
     */
    public function run(
        BulkActionDefinition $definition,
        iterable $records,
        array $input = [],
        ?SchemaValidator $fallbackValidator = null,
        ?WorkflowContext $workflowContext = null,
    ): BulkActionReport {
        $this->guards()->assertBulkOperationsAllowed();

        $normalizedInput = $this->normalizeInput($definition, $input, $fallbackValidator);
        $operationId = (string) Str::uuid7();
        $baseContext = $this->rootContext($definition, $workflowContext);
        $reversibility = $definition->reversibilityDefinition();
        $preparedRecords = $this->materializeRecords($records);
        $this->assertCommandFactories($definition, $preparedRecords, $normalizedInput);
        $total = count($preparedRecords);

        return WorkflowContext::scope($baseContext, function () use ($definition, $normalizedInput, $operationId, $baseContext, $reversibility, $preparedRecords, $total): BulkActionReport {
            return $this->connection()->transaction(function () use ($definition, $normalizedInput, $operationId, $baseContext, $reversibility, $preparedRecords, $total): BulkActionReport {
                $startEvent = Operation::start(
                    kind: 'bulk.'.$definition->name(),
                    parameters: $this->normalizeOperationParameters($definition, $preparedRecords, $normalizedInput, $reversibility),
                    reversibility: $this->persistedReversibility($reversibility),
                    actor: $baseContext->actor ?? throw new LogicException('Bulk action root context must carry a concrete actor.'),
                    parentOperationId: $baseContext->operationId,
                );
                $this->appendOperationEvent($operationId, $startEvent, expectedAggregateVersion: 0);

                $operation = Operation::reconstitute([$startEvent]);
                $results = [];
                $processed = 0;
                $passed = 0;
                $failed = 0;

                foreach ($preparedRecords as $record) {
                    $command = $definition->makeCommand($record, $normalizedInput);

                    try {
                        DispatchCommand::run($command, $this->nextCommandContext($baseContext, $operationId));

                        $results[] = new BulkActionRecordResult(
                            recordKey: $this->recordKey($record),
                            status: 'passed',
                            commandClass: $command::class,
                        );
                        $passed++;
                    } catch (\Throwable $e) {
                        $results[] = new BulkActionRecordResult(
                            recordKey: $this->recordKey($record),
                            status: 'failed',
                            errorMessage: $e->getMessage(),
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

                $report = new BulkActionReport(
                    operationId: $operationId,
                    actionName: $definition->name(),
                    reversibility: $reversibility,
                    input: $normalizedInput,
                    results: $results,
                );

                return $report;
            });
        });
    }

    public function revert(string $operationId, ?WorkflowContext $workflowContext = null): BulkActionRevertResult
    {
        try {
            $childOperationId = ($this->reverter ?? app(OperationReverter::class))
                ->revert($operationId, $workflowContext);

            return new BulkActionRevertResult(
                operationId: $operationId,
                status: 'accepted',
                message: sprintf('Revert queued under child operation [%s].', $childOperationId),
            );
        } catch (\Throwable $exception) {
            return new BulkActionRevertResult(
                operationId: $operationId,
                status: 'rejected',
                message: $exception->getMessage(),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeInput(
        BulkActionDefinition $definition,
        array $input,
        ?SchemaValidator $fallbackValidator,
    ): array {
        $mapped = $definition->mapInput($input);
        $validator = $definition->sharedValidatorOr($fallbackValidator);

        if ($validator === null) {
            return $mapped;
        }

        return $validator->validate($mapped);
    }

    private function recordKey(Model $record): string
    {
        return (string) ($record->getKey() ?? spl_object_id($record));
    }

    private function nextCommandContext(WorkflowContext $baseContext, ?string $operationId = null): WorkflowContext
    {
        return new WorkflowContext(
            correlationId: $baseContext->correlationId,
            commandId: (string) Str::uuid7(),
            parentEventId: $baseContext->parentEventId,
            actor: $baseContext->actor,
            operationId: $operationId ?? $baseContext->operationId,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeOperationParameters(
        BulkActionDefinition $definition,
        array $records,
        array $input,
        BulkActionReversibility $reversibility,
    ): array {
        $parameters = $input;
        unset($parameters['reversibility_context']);
        unset($parameters['authorization_document_keys']);

        $context = $reversibility->reversibilityContext();
        $documentKeys = $this->operationDocumentKeys($definition, $records, $input);

        if ($context !== []) {
            $parameters['reversibility_context'] = $context;
        }

        if ($documentKeys !== []) {
            $parameters['authorization_document_keys'] = $documentKeys;
        }

        return $parameters;
    }

    /**
     * @param  list<Model>  $records
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function operationDocumentKeys(BulkActionDefinition $definition, array $records, array $input): array
    {
        $documentKeys = [];

        foreach ($records as $record) {
            foreach ($definition->resolveOperationDocumentKeys($record, $input) as $documentKey) {
                $documentKeys[] = $documentKey;
            }
        }

        return array_values(array_unique($documentKeys));
    }

    private function persistedReversibility(BulkActionReversibility $reversibility): Reversibility
    {
        return match ($reversibility->kind) {
            'state_only' => Reversibility::StateOnly,
            'compensating' => Reversibility::Compensating,
            'irreversible' => Reversibility::Irreversible,
            default => throw new LogicException(sprintf(
                'Unsupported bulk action reversibility kind [%s].',
                $reversibility->kind,
            )),
        };
    }

    private function summarizeFailures(int $failed): string
    {
        return sprintf(
            '%d record%s failed during bulk execution.',
            $failed,
            $failed === 1 ? '' : 's',
        );
    }

    /**
     * @param  iterable<int, Model>  $records
     * @return list<Model>
     */
    private function materializeRecords(iterable $records): array
    {
        $materialized = [];

        foreach ($records as $record) {
            $materialized[] = $record;
        }

        return $materialized;
    }

    /**
     * @param  list<Model>  $records
     * @param  array<string, mixed>  $input
     */
    private function assertCommandFactories(
        BulkActionDefinition $definition,
        array $records,
        array $input,
    ): void {
        foreach ($records as $record) {
            $definition->makeCommand($record, $input);
        }
    }

    private function rootContext(
        BulkActionDefinition $definition,
        ?WorkflowContext $workflowContext,
    ): WorkflowContext {
        $resolvedActor = ActorFromAuth::resolve();

        if ($resolvedActor === 'System') {
            throw new LogicException(sprintf(
                'Bulk action [%s] requires a concrete actor identity unless a trusted workflow context is provided.',
                $definition->name(),
            ));
        }

        $ambient = WorkflowContext::current();
        $trustedAmbient = $ambient !== null
            && $ambient->actor !== null
            && $ambient->actor === $resolvedActor;
        $source = $workflowContext ?? ($trustedAmbient ? $ambient : null);

        if ($workflowContext !== null && ($workflowContext->actor === null || $workflowContext->actor === 'System')) {
            throw new LogicException(sprintf(
                'Bulk action [%s] rejects caller-supplied workflow contexts without a concrete authenticated actor.',
                $definition->name(),
            ));
        }

        if ($workflowContext !== null && $workflowContext->actor !== $resolvedActor) {
            throw new LogicException(sprintf(
                'Bulk action [%s] rejects untrusted workflow actor overrides.',
                $definition->name(),
            ));
        }

        return new WorkflowContext(
            correlationId: (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: $resolvedActor,
            operationId: $trustedAmbient ? $ambient?->operationId : null,
        );
    }

    private function shouldAppendProgress(int $processed, int $total): bool
    {
        return $processed === $total
            || $processed % 25 === 0;
    }

    private function appendOperationEvent(string $operationId, Event $event, ?int $expectedAggregateVersion): void
    {
        $this->events->append(
            $event,
            Operation::TYPE,
            $operationId,
            $expectedAggregateVersion,
            new AppendContext(operationId: $operationId),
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
