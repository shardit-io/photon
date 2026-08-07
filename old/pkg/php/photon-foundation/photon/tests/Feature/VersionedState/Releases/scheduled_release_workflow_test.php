<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\Commands\ScheduleRelease;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailureNotified;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Events\ReleaseScheduled;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleasePublishFailureNotifier;
use Init\Photon\VersionedState\Releases\ScheduledReleaseWorkflow;
use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowTimer;

final class ScheduledReleaseWorkflowFakeDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,args:list<mixed>}> */
    public array $started = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->started[] = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow($workflowClass, $workflowId, 'run-id', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

final class ScheduledReleaseWorkflowFakeTimer implements WorkflowTimer
{
    /** @var list<\DateTimeImmutable> */
    public array $sleptUntil = [];

    public function __construct(
        private readonly ?\Closure $onSleep = null,
    ) {}

    public function sleepUntil(\DateTimeImmutable $scheduledFor): \Generator
    {
        $this->sleptUntil[] = $scheduledFor;

        if ($this->onSleep !== null) {
            ($this->onSleep)($scheduledFor);
        }

        if (false) {
            yield null;
        }
    }
}

final class ScheduledReleaseWorkflowSpyNotifier extends ReleasePublishFailureNotifier
{
    /** @var list<array{releaseId:string,scheduledEventId:string,message:string}> */
    public array $deliveries = [];

    protected function deliver(string $releaseId, string $scheduledEventId, string $message): void
    {
        $this->deliveries[] = compact('releaseId', 'scheduledEventId', 'message');
    }
}

final class ScheduledReleaseWorkflowFlakyNotifier extends ReleasePublishFailureNotifier
{
    /** @var list<array{releaseId:string,scheduledEventId:string,message:string}> */
    public array $deliveries = [];

    private bool $shouldFail = true;

    protected function deliver(string $releaseId, string $scheduledEventId, string $message): void
    {
        if ($this->shouldFail) {
            $this->shouldFail = false;
            throw new \RuntimeException('mail transport unavailable');
        }

        $this->deliveries[] = compact('releaseId', 'scheduledEventId', 'message');
    }
}

final class ScheduledReleaseWorkflowThrowingDriver implements TemporalDriver
{
    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        throw new \RuntimeException('temporal frontend unavailable');
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    app()->bind(ConnectionInterface::class, fn () => app(DatabaseManager::class)->connection());
});

function withReleaseMutationAccess(\Closure $work, string $actor = 'ReleaseTestUser:user-1|Editor Jane'): mixed
{
    $app = app();
    $previous = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
    {
        public function __construct(private readonly string $actor) {}

        public function authorize(string $documentKey): string
        {
            if ($documentKey === 'releases') {
                return $this->actor;
            }

            throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previous);
    }
}

function releaseWorkflowContext(string $actor): WorkflowContext
{
    return new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: $actor);
}

function runScheduledReleaseWorkflow(
    WorkflowContext $context,
    string $releaseId,
    string $scheduledEventId,
    \DateTimeImmutable $scheduledFor,
): void {
    WorkflowContext::scope($context, function () use ($context, $releaseId, $scheduledEventId, $scheduledFor): void {
        $generator = app(ScheduledReleaseWorkflow::class)->run(
            $context,
            $releaseId,
            $scheduledEventId,
            $scheduledFor,
        );

        foreach ($generator as $_) {
            // drain the workflow generator to completion
        }
    });
}

it('refuses to persist a schedule without an ambient workflow context', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Contextless release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    expect(fn () => withReleaseMutationAccess(
        fn () => $bus->dispatch(new ScheduleRelease(
            aggregateId: $releaseId,
            expectedAggregateVersion: 1,
            scheduledFor: new \DateTimeImmutable('2026-05-20T09:00:00Z'),
        )),
    ))->toThrow(MissingWorkflowContextException::class);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);

    expect(array_values(array_filter($events, static fn (object $event): bool => $event instanceof ReleaseScheduled)))
        ->toHaveCount(0)
        ->and(Release::reconstitute($events)->status())->toBe(Release::STATUS_DRAFT);
});

it('schedules a release and starts the workflow after commit with the accepted token and due time', function (): void {
    $store = app(EventStore::class);
    $driver = new ScheduledReleaseWorkflowFakeDriver;
    $releaseId = (string) Str::uuid7();
    $scheduledFor = new \DateTimeImmutable('2026-05-20T09:00:00Z');

    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));

    $store->append(Release::create('Scheduled release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $ctx = releaseWorkflowContext('ReleaseTestUser:user-7|Scheduler Jane');

    withReleaseMutationAccess(fn () => DispatchCommand::run(
        new ScheduleRelease(
            aggregateId: $releaseId,
            expectedAggregateVersion: 1,
            scheduledFor: $scheduledFor,
        ),
        $ctx,
    ), actor: 'ReleaseTestUser:user-7|Scheduler Jane');

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $scheduled = array_values(array_filter(
        $events,
        static fn (object $event): bool => $event instanceof ReleaseScheduled,
    ));
    $release = Release::reconstitute($events);

    expect($scheduled)->toHaveCount(1)
        ->and($driver->started)->toHaveCount(1)
        ->and($driver->started[0]['workflow'])->toBe(ScheduledReleaseWorkflow::class)
        ->and($driver->started[0]['args'][0])->toEqual($ctx)
        ->and($driver->started[0]['args'][1])->toBe($releaseId)
        ->and($driver->started[0]['args'][2])->toBe($scheduled[0]->eventId)
        ->and($driver->started[0]['args'][3])->toEqual($scheduledFor)
        ->and($release->status())->toBe(Release::STATUS_SCHEDULED)
        ->and($release->activeScheduledEventId())->toBe($scheduled[0]->eventId);
});

it('publishes through the real publish handler as an explicit system execution when the timer elapses', function (): void {
    $store = app(EventStore::class);
    $timer = new ScheduledReleaseWorkflowFakeTimer;
    $releaseId = (string) Str::uuid7();

    app()->instance(WorkflowTimer::class, $timer);

    $store->append(Release::create('Scheduled publish'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $scheduled = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
    $store->append($scheduled, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $ctx = releaseWorkflowContext('ReleaseTestUser:user-9|Scheduler Sam');
    runScheduledReleaseWorkflow($ctx, $releaseId, $scheduled->eventId, $scheduled->scheduledFor);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $published = array_values(array_filter(
        $events,
        static fn (object $event): bool => $event instanceof ReleasePublished,
    ));
    $aggregate = Release::reconstitute($events);

    expect($timer->sleptUntil)->toHaveCount(1)
        ->and($published)->toHaveCount(1)
        ->and($published[0]->metadata->actor)->toBe('PhotonScheduledReleaseWorkflow:system')
        ->and($aggregate->status())->toBe(Release::STATUS_PUBLISHED);
});

it('continues to publish as a system execution after release permission is revoked post-scheduling', function (): void {
    $store = app(EventStore::class);
    $timer = new ScheduledReleaseWorkflowFakeTimer;
    $releaseId = (string) Str::uuid7();

    app()->instance(WorkflowTimer::class, $timer);

    $store->append(Release::create('Revoked permission release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $scheduled = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
    $store->append($scheduled, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
        }
    });

    $ctx = releaseWorkflowContext('ReleaseTestUser:user-11|Scheduler Una');
    runScheduledReleaseWorkflow($ctx, $releaseId, $scheduled->eventId, $scheduled->scheduledFor);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $published = array_values(array_filter(
        $events,
        static fn (object $event): bool => $event instanceof ReleasePublished,
    ));

    expect($published)->toHaveCount(1)
        ->and($published[0]->metadata->actor)->toBe('PhotonScheduledReleaseWorkflow:system');
});

it('skips a stale schedule token after the release is rescheduled', function (): void {
    $store = app(EventStore::class);
    $timer = new ScheduledReleaseWorkflowFakeTimer;
    $releaseId = (string) Str::uuid7();
    $observed = [];

    app()->instance(WorkflowTimer::class, $timer);
    app()->instance(PhotonActivity::CONTAINER_DISPATCHER_KEY, function (PublishRelease $command) use (&$observed): void {
        $observed[] = $command;
    });

    try {
        $store->append(Release::create('Rescheduled release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
        $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
        $first = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
        $store->append($first, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

        $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
        $second = $release->schedule(new \DateTimeImmutable('2026-05-02T09:00:00Z'));
        $store->append($second, Release::TYPE, $releaseId, expectedAggregateVersion: 2);

        runScheduledReleaseWorkflow(
            releaseWorkflowContext('ReleaseTestUser:user-3|Scheduler Rae'),
            $releaseId,
            $first->eventId,
            $first->scheduledFor,
        );
    } finally {
        app()->forgetInstance(PhotonActivity::CONTAINER_DISPATCHER_KEY);
    }

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);

    expect($observed)->toBe([])
        ->and(array_values(array_filter($events, static fn (object $event): bool => $event instanceof ReleasePublishFailed)))
        ->toHaveCount(0);
});

it('skips a stale schedule token after cancel or manual publish races', function (): void {
    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Race release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $cancelledSchedule = $release->schedule(new \DateTimeImmutable('2026-05-03T09:00:00Z'));
    $store->append($cancelledSchedule, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $cancelTimer = new ScheduledReleaseWorkflowFakeTimer(function () use ($store, $releaseId): void {
        $current = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
        $store->append($current->cancel('Operator cancelled'), Release::TYPE, $releaseId, expectedAggregateVersion: $current->version());
    });

    app()->instance(WorkflowTimer::class, $cancelTimer);

    runScheduledReleaseWorkflow(
        releaseWorkflowContext('ReleaseTestUser:user-4|Scheduler Kai'),
        $releaseId,
        $cancelledSchedule->eventId,
        $cancelledSchedule->scheduledFor,
    );

    $manualReleaseId = (string) Str::uuid7();
    $store->append(Release::create('Manual publish race'), Release::TYPE, $manualReleaseId, expectedAggregateVersion: 0);
    $manualRelease = Release::reconstitute($store->loadStream(Release::TYPE, $manualReleaseId));
    $manualSchedule = $manualRelease->schedule(new \DateTimeImmutable('2026-05-04T09:00:00Z'));
    $store->append($manualSchedule, Release::TYPE, $manualReleaseId, expectedAggregateVersion: 1);

    $publishTimer = new ScheduledReleaseWorkflowFakeTimer(function () use ($store, $manualReleaseId): void {
        $current = Release::reconstitute($store->loadStream(Release::TYPE, $manualReleaseId));
        $store->append($current->publish(), Release::TYPE, $manualReleaseId, expectedAggregateVersion: $current->version());
    });

    app()->instance(WorkflowTimer::class, $publishTimer);

    runScheduledReleaseWorkflow(
        releaseWorkflowContext('ReleaseTestUser:user-5|Scheduler Lee'),
        $manualReleaseId,
        $manualSchedule->eventId,
        $manualSchedule->scheduledFor,
    );

    $cancelEvents = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $publishEvents = iterator_to_array($store->loadStream(Release::TYPE, $manualReleaseId), false);

    expect(array_values(array_filter($cancelEvents, static fn (object $event): bool => $event instanceof ReleasePublishFailed)))
        ->toHaveCount(0)
        ->and(array_values(array_filter($publishEvents, static fn (object $event): bool => $event instanceof ReleasePublishFailed)))
        ->toHaveCount(0);
});

it('records a blocked scheduled publish once and notifies once for the persisted failure', function (): void {
    $store = app(EventStore::class);
    $dependencyId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    $notifier = new ScheduledReleaseWorkflowSpyNotifier;

    app()->instance(WorkflowTimer::class, new ScheduledReleaseWorkflowFakeTimer);
    app()->instance(ReleasePublishFailureNotifier::class, $notifier);

    $store->append(Release::create('Dependency'), Release::TYPE, $dependencyId, expectedAggregateVersion: 0);
    $store->append(Release::create('Blocked release', [$dependencyId]), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $scheduled = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
    $store->append($scheduled, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $ctx = releaseWorkflowContext('ReleaseTestUser:user-6|Scheduler Nia');

    runScheduledReleaseWorkflow($ctx, $releaseId, $scheduled->eventId, $scheduled->scheduledFor);
    runScheduledReleaseWorkflow($ctx, $releaseId, $scheduled->eventId, $scheduled->scheduledFor);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $failed = array_values(array_filter(
        $events,
        static fn (object $event): bool => $event instanceof ReleasePublishFailed,
    ));
    $aggregate = Release::reconstitute($events);

    expect($failed)->toHaveCount(1)
        ->and($failed[0]->scheduledEventId)->toBe($scheduled->eventId)
        ->and($failed[0]->metadata->isInternal)->toBeTrue()
        ->and($aggregate->status())->toBe(Release::STATUS_DRAFT)
        ->and($aggregate->scheduledFor())->toBeNull()
        ->and($notifier->deliveries)->toHaveCount(1)
        ->and($notifier->deliveries[0]['message'])->toContain('not published');
});

it('retries notification delivery after the failure event is already persisted', function (): void {
    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();
    $notifier = new ScheduledReleaseWorkflowFlakyNotifier;

    app()->instance(ReleasePublishFailureNotifier::class, $notifier);

    $store->append(Release::create('Retry notified release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $scheduled = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
    $store->append($scheduled, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $activity = app(\Init\Photon\VersionedState\Releases\RecordReleasePublishFailureActivity::class);
    $ctx = releaseWorkflowContext('ReleaseTestUser:user-7|Scheduler Nox');

    expect(fn () => WorkflowContext::scope($ctx, fn () => $activity->record(
        $releaseId,
        $scheduled->eventId,
        'Dependency release has not published.',
    )))->toThrow(\RuntimeException::class);

    WorkflowContext::scope($ctx, fn () => $activity->record(
        $releaseId,
        $scheduled->eventId,
        'Dependency release has not published.',
    ));

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);

    expect(array_values(array_filter($events, static fn (object $event): bool => $event instanceof ReleasePublishFailed)))
        ->toHaveCount(1)
        ->and(array_values(array_filter($events, static fn (object $event): bool => $event instanceof ReleasePublishFailureNotified)))
        ->toHaveCount(1)
        ->and($notifier->deliveries)->toHaveCount(1);
});

it('records a release failure when the workflow cannot be started after commit', function (): void {
    $store = app(EventStore::class);
    $driver = new ScheduledReleaseWorkflowThrowingDriver;
    $notifier = new ScheduledReleaseWorkflowSpyNotifier;
    $releaseId = (string) Str::uuid7();

    app()->instance(ReleasePublishFailureNotifier::class, $notifier);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));

    $store->append(Release::create('Workflow start failure release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $ctx = releaseWorkflowContext('ReleaseTestUser:user-8|Scheduler Ola');

    expect(fn () => withReleaseMutationAccess(fn () => DispatchCommand::run(
        new ScheduleRelease(
            aggregateId: $releaseId,
            expectedAggregateVersion: 1,
            scheduledFor: new \DateTimeImmutable('2026-05-20T09:00:00Z'),
        ),
        $ctx,
    ), actor: 'ReleaseTestUser:user-8|Scheduler Ola'))->toThrow(\RuntimeException::class);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);
    $failed = array_values(array_filter(
        $events,
        static fn (object $event): bool => $event instanceof ReleasePublishFailed,
    ));
    $aggregate = Release::reconstitute($events);

    expect($failed)->toHaveCount(1)
        ->and($failed[0]->message)->toBe('Scheduled release workflow could not start.')
        ->and($aggregate->status())->toBe(Release::STATUS_DRAFT)
        ->and($notifier->deliveries)->toHaveCount(1);
});
