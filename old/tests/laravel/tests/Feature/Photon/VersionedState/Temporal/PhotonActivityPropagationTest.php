<?php

declare(strict_types=1);

use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class FakePropagationCommand extends Command {}

/**
 * Test double that exposes the protected propagate() helper. Verifying the
 * scope-seeding contract via propagate() is a strict superset of verifying
 * dispatch() — dispatch() is just `propagate(fn () => $bus->dispatch(...))`,
 * and the final CommandBus class cannot be safely mocked here, so testing
 * the helper directly is both more correct and more isolated.
 */
final class PropagationProbeActivity extends PhotonActivity
{
    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function probe(\Closure $work): mixed
    {
        return $this->propagate($work);
    }

    public function callDispatch(Command $cmd): void
    {
        $this->dispatch($cmd);
    }
}

it('propagate() seeds CausationContext correlation+command from WorkflowContext', function (): void {
    /** @var CausationContext $causation */
    $causation = app(CausationContext::class);
    $activity = new PropagationProbeActivity;
    $ctx = new WorkflowContext('corr-W', 'cmd-W', 'evt-parent', 'actor:1');

    $observed = null;
    WorkflowContext::scope($ctx, function () use ($activity, $causation, &$observed): void {
        $activity->probe(function () use ($causation, &$observed): void {
            $observed = [
                'corr' => $causation->currentCorrelationId(),
                'cmd' => $causation->currentCommandId(),
            ];
        });
    });

    expect($observed)->toBe(['corr' => 'corr-W', 'cmd' => 'cmd-W'])
        ->and($causation->currentCorrelationId())->toBeNull()
        ->and($causation->currentCommandId())->toBeNull();
});

it('propagate() refuses to run without an active WorkflowContext', function (): void {
    $activity = new PropagationProbeActivity;

    expect(fn () => $activity->probe(fn () => null))
        ->toThrow(MissingWorkflowContextException::class);
});

it('dispatch() refuses to run without an active WorkflowContext', function (): void {
    $activity = new PropagationProbeActivity;

    expect(fn () => $activity->callDispatch(new FakePropagationCommand))
        ->toThrow(MissingWorkflowContextException::class);
});

it('dispatch() actually pushes the command through the resolved dispatcher while the triad is live', function (): void {
    /** @var CausationContext $causation */
    $causation = app(CausationContext::class);

    $observed = [];
    app()->instance(PhotonActivity::CONTAINER_DISPATCHER_KEY, function (Command $cmd) use (&$observed, $causation): void {
        $observed[] = [
            'cmd' => $cmd::class,
            'corr' => $causation->currentCorrelationId(),
            'cmdId' => $causation->currentCommandId(),
        ];
    });

    try {
        $activity = new PropagationProbeActivity;
        $ctx = new WorkflowContext('corr-D', 'cmd-D', 'evt-X', 'actor:7');

        WorkflowContext::scope($ctx, function () use ($activity): void {
            $activity->callDispatch(new FakePropagationCommand);
        });

        expect($observed)->toBe([
            [
                'cmd' => FakePropagationCommand::class,
                'corr' => 'corr-D',
                'cmdId' => 'cmd-D',
            ],
        ]);
    } finally {
        app()->forgetInstance(PhotonActivity::CONTAINER_DISPATCHER_KEY);
    }
});
