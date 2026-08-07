<?php

use Init\Photon\VersionedState\Files\Sagas\CleanupStagedUploadsOnEntityCreationFailure;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\ReplayContext;

it('does not crash during replay', function () {
    $context = new WorkflowContext('corr-1', 'cmd-1', 'ev-1');
    $event = new EntityCreationFailed('attempt-1', 'agg', 'id', [['field' => 'f', 'reference' => []]], 'reason');
    $start = new SagaStart($event, 'agg', 'id', 1, 'ev-1');

    app(ReplayContext::class)->startReplay();
    try {
        $saga = app(CleanupStagedUploadsOnEntityCreationFailure::class);
        $saga->run($context, $start);
        expect(true)->toBeTrue();
    } finally {
        app(ReplayContext::class)->stopReplay();
    }
});
