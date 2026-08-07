<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Foundation;

use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Exceptions\SideEffectDuringReplayException;
use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\DispatchingWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\HelloWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\ReplaySensitiveWorkflow;
use Tests\TestCase;

final class TemporalContractFakeDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,sa:array<string,mixed>,memo:array<string,mixed>,args:array<int,mixed>}> */
    public array $started = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        $this->started[] = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'sa' => $searchAttributes,
            'memo' => $memo,
            'args' => $args,
        ];

        return new StartedWorkflow($workflowClass, $workflowId, 'run-id', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

final class TemporalContractRecordedCommand extends Command {}

/**
 * Foundation regression sub-suite — Temporal contract.
 *
 * Composes WorkflowContext + WorkflowClient + PhotonActivity dispatcher
 * seam + ReplayContext-driven replay-safety into scenario-level
 * coverage. Per-class unit tests already pin each primitive (see
 * Temporal/WorkflowClientTest, Temporal/PhotonActivityPropagationTest,
 * Testing/WorkflowTestCaseTest); this file proves the primitives compose
 * end-to-end through the WorkflowTestCase harness.
 */
final class TemporalContractTest extends TestCase
{
    use InteractsWithWorkflow;

    protected function tearDown(): void
    {
        $this->releaseWorkflowScenario();
        parent::tearDown();
    }

    public function test_workflow_runs_under_a_well_formed_workflow_context(): void
    {
        $ctx = new WorkflowContext('corr-temporal-1', 'cmd-temporal-1', 'evt-parent-1', 'actor:tester');

        $run = $this->withWorkflowContext($ctx)->runWorkflow(
            HelloWorkflow::class,
            entrypoint: fn (HelloWorkflow $w) => $w->run('temporal'),
        );

        $this->assertSame('hello temporal', $run->returnValue());
        $this->assertSame($ctx, $run->workflowContext());
        $this->assertSame('corr-temporal-1', $run->workflowContext()->correlationId);
        $this->assertSame('cmd-temporal-1', $run->workflowContext()->commandId);
        $this->assertSame('evt-parent-1', $run->workflowContext()->parentEventId);
        $this->assertSame('actor:tester', $run->workflowContext()->actor);
        $this->assertNull(
            WorkflowContext::current(),
            'Ambient WorkflowContext must unwind once the scope returns.',
        );
    }

    public function test_workflow_client_refuses_to_start_without_workflow_context(): void
    {
        $driver = new TemporalContractFakeDriver;
        $client = new WorkflowClient($driver, [
            'address' => 'temporal:7233',
            'namespace' => 'default',
            'task_queue' => 'photon-default',
            'search_attributes_enabled' => true,
            'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
        ]);

        $thrown = null;
        try {
            $client->start('App\\SampleWorkflow', null, ['payload' => 1]);
        } catch (MissingWorkflowContextException $e) {
            $thrown = $e;
        }

        $this->assertNotNull(
            $thrown,
            'WorkflowClient::start() must reject a null WorkflowContext with MissingWorkflowContextException.',
        );
        $this->assertSame(
            [],
            $driver->started,
            'No workflow may reach the Temporal driver when the context guard fires.',
        );
    }

    public function test_activity_dispatch_propagates_correlation_id_and_command_id_into_the_command_bus(): void
    {
        /** @var CausationContext $causation */
        $causation = app(CausationContext::class);

        /** @var list<array{cmd:Command,corr:?string,cmdId:?string}> $observed */
        $observed = [];
        app()->instance(
            PhotonActivity::CONTAINER_DISPATCHER_KEY,
            function (Command $cmd) use (&$observed, $causation): void {
                $observed[] = [
                    'cmd' => $cmd,
                    'corr' => $causation->currentCorrelationId(),
                    'cmdId' => $causation->currentCommandId(),
                ];
            },
        );

        try {
            $command = new TemporalContractRecordedCommand;
            $ctx = new WorkflowContext('corr-activity-7', 'cmd-activity-7');

            $run = $this->withWorkflowContext($ctx)->runWorkflow(
                DispatchingWorkflow::class,
                entrypoint: fn (DispatchingWorkflow $w) => $w->run($command),
            );

            $this->assertSame('dispatched', $run->returnValue());
            $this->assertCount(1, $observed);
            $this->assertSame($command, $observed[0]['cmd']);
            $this->assertSame('corr-activity-7', $observed[0]['corr']);
            $this->assertSame('cmd-activity-7', $observed[0]['cmdId']);

            $this->assertNull(
                $causation->currentCorrelationId(),
                'CausationContext correlation must unwind once the activity scope closes.',
            );
            $this->assertNull(
                $causation->currentCommandId(),
                'CausationContext command id must unwind once the activity scope closes.',
            );
        } finally {
            app()->forgetInstance(PhotonActivity::CONTAINER_DISPATCHER_KEY);
        }
    }

    public function test_assert_no_side_effects_during_replay_surfaces_unguarded_outbound_effects(): void
    {
        $run = $this->runWorkflow(
            ReplaySensitiveWorkflow::class,
            entrypoint: fn (ReplaySensitiveWorkflow $w) => $w->run(),
        );

        $this->assertSame('live', $run->returnValue());

        $thrown = null;
        try {
            $this->assertNoSideEffectsDuringReplay($run);
        } catch (SideEffectDuringReplayException $e) {
            $thrown = $e;
        }

        $this->assertNotNull(
            $thrown,
            'assertNoSideEffectsDuringReplay() must surface a SideEffectDuringReplayException for a workflow whose outbound branch lacks an isReplaying() guard.',
        );
    }
}
