<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Filament\Sagas\SagaMonitorResource;
use Init\Photon\VersionedState\Sagas\SagaStartView;

it('builds a temporal web url from durable saga start state and authorizes the monitor resource', function (): void {
    config()->set('photon.temporal.web_url', 'https://temporal.example.test');
    config()->set('photon.versioned_state.temporal.namespace', 'photon-test');

    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return $documentKey === 'sagas';
        }
    });

    DB::table('photon_saga_starts')->insert([
        'event_id' => '0195f1dc-ef34-7fd3-9a15-8e723acb3e10',
        'event_type' => 'Tests\\OrderPlaced',
        'aggregate_type' => 'orders',
        'aggregate_id' => 'ord-monitor-1',
        'aggregate_version' => 1,
        'workflow_class' => \Init\Commerce\Order\Sagas\PaymentSaga::class,
        'status' => 'completed',
        'retry_count' => 1,
        'failure_message' => null,
        'last_attempted_at' => now(),
        'started_at' => now(),
        'terminal_at' => now(),
        'started_workflow_id' => 'wf-monitor-1',
        'started_run_id' => 'run-monitor-1',
        'task_queue' => 'photon-sagas',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $record = SagaStartView::query()
        ->where('event_id', '0195f1dc-ef34-7fd3-9a15-8e723acb3e10')
        ->where('workflow_class', \Init\Commerce\Order\Sagas\PaymentSaga::class)
        ->firstOrFail();

    expect(SagaMonitorResource::canViewAny())->toBeTrue()
        ->and(SagaMonitorResource::shouldRegisterNavigation())->toBeTrue()
        ->and($record->temporalWebUrl())->toBe('https://temporal.example.test/namespaces/photon-test/workflows/wf-monitor-1/run-monitor-1');
});
