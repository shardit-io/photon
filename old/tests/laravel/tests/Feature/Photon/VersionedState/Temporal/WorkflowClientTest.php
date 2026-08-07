<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\Exceptions\TemporalUnavailableException;
use Init\Photon\VersionedState\Temporal\Exceptions\WorkflowIdentityCollisionException;
use Init\Photon\VersionedState\Temporal\HealthStatus;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class WorkflowClientFakeDriver implements TemporalDriver
{
    /** @var array<string, mixed> */
    public array $capture = [];

    /** @var array<string, StartedWorkflow> */
    public array $startedByWorkflowId = [];

    /** @var list<string> */
    public array $attemptedWorkflowIds = [];

    public function __construct(
        private bool $advanced = true,
        private bool $pingThrows = false,
    ) {}

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        $this->capture = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'taskQueue' => $taskQueue,
            'sa' => $searchAttributes,
            'memo' => $memo,
            'args' => $args,
        ];

        $this->attemptedWorkflowIds[] = $workflowId;

        return $this->startedByWorkflowId[$workflowId]
            ??= new StartedWorkflow(
                $workflowClass,
                $workflowId,
                'run-'.(count($this->startedByWorkflowId) + 1),
                $taskQueue,
            );
    }

    public function ping(): void
    {
        if ($this->pingThrows) {
            throw new RuntimeException('unreachable');
        }
    }

    public function supportsAdvancedVisibility(): bool
    {
        return $this->advanced;
    }
}

final class WorkflowClientTemporalAlreadyStarted extends RuntimeException
{
    public function __construct(
        public readonly StartedWorkflow $startedWorkflow,
    ) {
        parent::__construct('Temporal workflow already started.');
    }
}

final class WorkflowClientConflictNormalizingDriver implements TemporalDriver
{
    /** @var list<string> */
    public array $attemptedWorkflowIds = [];

    /** @var list<string> */
    public array $normalizedConflictWorkflowIds = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        $this->attemptedWorkflowIds[] = $workflowId;

        try {
            return $this->transportStartWorkflow($workflowId, $workflowClass, $taskQueue);
        } catch (WorkflowClientTemporalAlreadyStarted $exception) {
            $this->normalizedConflictWorkflowIds[] = $workflowId;

            return $exception->startedWorkflow;
        }
    }

    private function transportStartWorkflow(string $workflowId, string $workflowClass, string $taskQueue): StartedWorkflow
    {
        if (isset($this->startedByWorkflowId[$workflowId])) {
            throw new WorkflowClientTemporalAlreadyStarted($this->startedByWorkflowId[$workflowId]);
        }

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow(
            $workflowClass,
            $workflowId,
            'run-'.(count($this->startedByWorkflowId) + 1),
            $taskQueue,
        );
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

function makeClient(?TemporalDriver $driver, array $configOverrides = [], ?\Closure $logger = null): WorkflowClient
{
    $config = array_replace([
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 3, 'base_delay_ms' => 0],
    ], $configOverrides);

    return new WorkflowClient($driver, $config, $logger);
}

it('refuses start() without a WorkflowContext', function (): void {
    $client = makeClient(new WorkflowClientFakeDriver);

    expect(fn () => $client->start('App\\PublishReleaseWorkflow', null))
        ->toThrow(MissingWorkflowContextException::class);
});

it('start() stamps correlation_id+command_id as search attributes when advanced visibility is on', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: true);
    $client = makeClient($driver);
    $ctx = new WorkflowContext('corr-7', 'cmd-9', 'evt-1', 'user:1');

    $handle = $client->start('App\\PublishReleaseWorkflow', $ctx, ['payload' => 1]);

    expect($handle)->toBeInstanceOf(StartedWorkflow::class)
        ->and($handle->workflowClass)->toBe('App\\PublishReleaseWorkflow')
        ->and($handle->workflowId)->toBe('event:evt-1:App.PublishReleaseWorkflow')
        ->and($driver->capture['sa'])->toBe(['correlation_id' => 'corr-7', 'command_id' => 'cmd-9'])
        ->and($driver->capture['memo'])->toBe([])
        ->and($driver->capture['taskQueue'])->toBe('photon-default')
        ->and($driver->capture['workflowId'])->toBe('event:evt-1:App.PublishReleaseWorkflow');
});

it('start() falls back to memo and logs cluster-lacks-AV reason when SA enabled but cluster unsupported', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: false);

    $logged = [];
    $logger = function (string $message) use (&$logged): void {
        $logged[] = $message;
    };

    // Config has search_attributes_enabled=true (default in makeClient) but
    // the driver reports advanced=false → cluster missing ES branch.
    $client = makeClient($driver, [], $logger);
    $ctx = new WorkflowContext('corr-A', 'cmd-B');

    $first = $client->start('App\\WfA', $ctx);
    $retry = $client->start('App\\WfA', $ctx);

    expect(count($logged))->toBe(1)
        ->and($logged[0])->toContain('cluster lacks advanced visibility')
        ->and($first->workflowClass)->toBe('App\\WfA')
        ->and($retry->workflowClass)->toBe('App\\WfA')
        ->and($first->workflowId)->toBe('command:cmd-B')
        ->and($retry->workflowId)->toBe('command:cmd-B')
        ->and($retry->runId)->toBe($first->runId)
        ->and($driver->capture['sa'])->toBe([])
        ->and($driver->capture['memo'])->toBe(['correlation_id' => 'corr-A', 'command_id' => 'cmd-B'])
        ->and($driver->attemptedWorkflowIds)->toBe([
            'command:cmd-B',
            'command:cmd-B',
        ]);
})->group('temporal');

it('start() derives direct workflow ids from command id so repeated starts reuse the same Temporal execution', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: true);
    $client = makeClient($driver);
    $ctx = new WorkflowContext('corr-direct', 'cmd-direct', actor: 'user:9');

    $first = $client->start('App\\TwoPhaseUploadWorkflow', $ctx, $ctx, ['field' => 'hero_image']);
    $retry = $client->start('App\\TwoPhaseUploadWorkflow', $ctx, $ctx, ['field' => 'hero_image']);

    expect($first->workflowId)->toBe($retry->workflowId)
        ->and($first->workflowId)->toBe('command:cmd-direct')
        ->and($first->runId)->toBe($retry->runId)
        ->and($driver->attemptedWorkflowIds)->toBe([
            'command:cmd-direct',
            'command:cmd-direct',
        ]);
});

it('start() rejects a different direct workflow class when one command context already maps to another accepted workflow', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: true);
    $client = makeClient($driver);
    $ctx = new WorkflowContext('corr-edge', 'cmd-edge', actor: 'user:12');

    $first = $client->start('App\\WfA', $ctx);

    expect(fn () => $client->start('App\\WfB', $ctx))
        ->toThrow(WorkflowIdentityCollisionException::class);

    expect($first->workflowId)->toBe('command:cmd-edge')
        ->and($driver->attemptedWorkflowIds)->toBe([
            'command:cmd-edge',
            'command:cmd-edge',
        ]);
});

it('start() derives event-driven workflow ids from parent event id plus workflow class so retriggers ignore fresh command ids', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: true);
    $client = makeClient($driver);

    $first = $client->start(
        'App\\PaymentSaga',
        new WorkflowContext('corr-1', 'cmd-1', 'evt-parent-42', 'user:1'),
        ['payload' => 1],
    );
    $retry = $client->start(
        'App\\PaymentSaga',
        new WorkflowContext('corr-2', 'cmd-2', 'evt-parent-42', 'user:7'),
        ['payload' => 1],
    );
    $otherSaga = $client->start(
        'App\\EmailSaga',
        new WorkflowContext('corr-3', 'cmd-3', 'evt-parent-42', 'user:7'),
        ['payload' => 1],
    );

    expect($first->workflowId)->toBe('event:evt-parent-42:App.PaymentSaga')
        ->and($retry->workflowId)->toBe($first->workflowId)
        ->and($retry->runId)->toBe($first->runId)
        ->and($otherSaga->workflowId)->toBe('event:evt-parent-42:App.EmailSaga')
        ->and($otherSaga->workflowId)->not->toBe($first->workflowId);
});

it('start() treats a driver-normalized duplicate-start conflict as the canonical accepted workflow', function (): void {
    $driver = new WorkflowClientConflictNormalizingDriver;
    $client = makeClient($driver);
    $ctx = new WorkflowContext('corr-dup', 'cmd-dup', 'evt-parent-dup', 'user:4');

    $first = $client->start('App\\PaymentSaga', $ctx, ['payload' => 1]);
    $duplicate = $client->start(
        'App\\PaymentSaga',
        new WorkflowContext('corr-dup-2', 'cmd-dup-2', 'evt-parent-dup', 'user:5'),
        ['payload' => 1],
    );

    expect($duplicate->workflowId)->toBe($first->workflowId)
        ->and($duplicate->runId)->toBe($first->runId)
        ->and($driver->normalizedConflictWorkflowIds)->toBe([
            'event:evt-parent-dup:App.PaymentSaga',
        ])
        ->and($driver->attemptedWorkflowIds)->toBe([
            'event:evt-parent-dup:App.PaymentSaga',
            'event:evt-parent-dup:App.PaymentSaga',
        ]);
});

it('start() logs the config-disabled reason when search_attributes_enabled=false (operator intent, not outage)', function (): void {
    $driver = new WorkflowClientFakeDriver(advanced: true); // cluster supports AV

    $logged = [];
    $logger = function (string $message) use (&$logged): void {
        $logged[] = $message;
    };

    $client = makeClient($driver, ['search_attributes_enabled' => false], $logger);
    $ctx = new WorkflowContext('corr-Q', 'cmd-Q');

    $client->start('App\\Wf', $ctx);

    expect(count($logged))->toBe(1)
        ->and($logged[0])->toContain('search_attributes_enabled=false')
        ->and($logged[0])->not->toContain('cluster lacks');
});

it('healthcheck returns Unconfigured when address is empty', function (): void {
    $client = makeClient(new WorkflowClientFakeDriver, ['address' => '']);

    expect($client->healthcheck())->toBe(HealthStatus::Unconfigured);
});

it('healthcheck returns Healthy when driver responds', function (): void {
    $client = makeClient(new WorkflowClientFakeDriver);

    expect($client->healthcheck())->toBe(HealthStatus::Healthy);
});

it('healthcheck returns Unhealthy when driver throws', function (): void {
    $client = makeClient(new WorkflowClientFakeDriver(pingThrows: true));

    expect($client->healthcheck())->toBe(HealthStatus::Unhealthy);
});

it('reconnect exits successfully after a transient failure', function (): void {
    $attempts = 0;
    $driver = new class($attempts) implements TemporalDriver
    {
        public function __construct(private int &$attempts) {}

        public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
        {
            return new StartedWorkflow($workflowClass, $workflowId, 'run', $taskQueue);
        }

        public function ping(): void
        {
            $this->attempts++;
            if ($this->attempts < 2) {
                throw new RuntimeException('flap');
            }
        }

        public function supportsAdvancedVisibility(): bool
        {
            return true;
        }
    };

    $client = makeClient($driver);

    $client->reconnect();

    expect($attempts)->toBe(2);
});

it('reconnect throws TemporalUnavailableException after max attempts', function (): void {
    $client = makeClient(new WorkflowClientFakeDriver(pingThrows: true), [
        'reconnect' => ['max_attempts' => 2, 'base_delay_ms' => 0],
    ]);

    expect(fn () => $client->reconnect())
        ->toThrow(TemporalUnavailableException::class);
});
