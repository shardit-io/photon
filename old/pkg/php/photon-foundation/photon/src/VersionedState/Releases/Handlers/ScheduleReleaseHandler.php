<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\ScheduleRelease;
use Init\Photon\VersionedState\Releases\DependencyGate;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\RecordReleasePublishFailureActivity;
use Init\Photon\VersionedState\Releases\ScheduledReleaseWorkflow;
use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class ScheduleReleaseHandler
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly DependencyGate $dependencies,
        private readonly ReleaseMutationGuard $guard,
        private readonly RecordReleasePublishFailureActivity $failureActivity,
        private readonly WorkflowClient $workflows,
    ) {}

    public function handle(ScheduleRelease $command): void
    {
        $context = WorkflowContext::current();

        if ($context === null) {
            throw MissingWorkflowContextException::forWorkflowClass(ScheduledReleaseWorkflow::class);
        }

        $actor = $this->guard->authorize();
        $aggregate = Release::reconstitute($this->events->loadStream(Release::TYPE, $command->aggregateId));

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf('Cannot schedule missing release [%s].', $command->aggregateId));
        }

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                Release::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $this->dependencies->assertNoSelfDependency($command->aggregateId, $aggregate->dependsOnReleaseIds());
        $this->dependencies->assertReferencedReleasesExist($aggregate->dependsOnReleaseIds());

        $event = $this->guard->stampActor(
            $aggregate->schedule($command->scheduledFor),
            $actor,
        );

        $this->events->append(
            $event,
            Release::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );

        $workflowContext = new WorkflowContext(
            correlationId: $context->correlationId,
            commandId: $context->commandId,
            parentEventId: $context->parentEventId,
            actor: $actor,
        );

        $this->connection()->afterCommit(function () use ($workflowContext, $command, $event): void {
            try {
                $this->workflows->start(
                    ScheduledReleaseWorkflow::class,
                    $workflowContext,
                    $workflowContext,
                    $command->aggregateId,
                    $event->eventId,
                    $command->scheduledFor,
                );
            } catch (\Throwable $exception) {
                if (function_exists('report')) {
                    report($exception);
                }

                WorkflowContext::scope($workflowContext, function () use ($command, $event): void {
                    $this->failureActivity->record(
                        $command->aggregateId,
                        $event->eventId,
                        'Scheduled release workflow could not start.',
                    );
                });

                throw $exception;
            }
        });
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
