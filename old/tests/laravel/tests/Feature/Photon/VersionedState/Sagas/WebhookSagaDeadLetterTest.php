<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Sagas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Order\Events\OrderPlaced;
use Init\Commerce\Order\Sagas\OrderWebhookSender;
use Init\Commerce\Order\Sagas\WebhookSaga;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithWorkflow;
use Tests\TestCase;

final class AlwaysFailingWebhookSender implements OrderWebhookSender
{
    public function deliver(string $url, array $payload): int
    {
        throw new \RuntimeException('webhook endpoint unavailable');
    }
}

final class WebhookSagaDeadLetterTest extends TestCase
{
    use InteractsWithWorkflow;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('commerce.sagas.webhooks.max_attempts', 3);
        $this->app->instance(OrderWebhookSender::class, new AlwaysFailingWebhookSender);
    }

    protected function tearDown(): void
    {
        $this->releaseWorkflowScenario();
        parent::tearDown();
    }

    public function test_webhook_saga_marks_dead_letter_and_persists_retry_count(): void
    {
        $orderId = (string) Str::uuid7();

        $start = new SagaStart(
            new OrderPlaced(
                orderId: $orderId,
                orderNumber: 'ORD-DEAD',
                currency: 'KZT',
                totalAmount: '3000.00',
                customerSnapshot: [],
                webhookUrls: ['https://hooks.example.test/dead-letter'],
            ),
            'orders',
            $orderId,
            1,
        );

        DB::table('photon_saga_starts')->insert([
            'event_id' => $start->eventId(),
            'event_type' => $start->eventType(),
            'aggregate_type' => $start->aggregateType(),
            'aggregate_id' => $start->aggregateId(),
            'aggregate_version' => $start->aggregateVersion(),
            'workflow_class' => WebhookSaga::class,
            'status' => SagaLifecycleStore::STATUS_STARTED,
            'retry_count' => 0,
            'failure_message' => null,
            'last_attempted_at' => null,
            'started_at' => now(),
            'terminal_at' => null,
            'started_workflow_id' => 'wf-dead-letter',
            'started_run_id' => 'run-dead-letter',
            'task_queue' => 'photon-sagas',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7());

        $run = $this->withWorkflowContext($context)->runWorkflow(
            WebhookSaga::class,
            fn (WebhookSaga $workflow) => $workflow->run($context, $start),
        );

        $result = $run->returnValue();

        if ($result instanceof \Generator) {
            WorkflowContext::scope($context, static function () use ($result): void {
                iterator_to_array($result, false);
            });
        }

        $row = DB::table('photon_saga_starts')
            ->where('event_id', $start->eventId())
            ->where('workflow_class', WebhookSaga::class)
            ->first();

        $eventTypes = DB::table(EventStore::TABLE)
            ->where('aggregate_id', $start->aggregateId())
            ->pluck('event_type')
            ->all();

        self::assertNotNull($row);
        self::assertSame(SagaLifecycleStore::STATUS_DEAD_LETTERED, $row->status);
        self::assertSame(2, $row->retry_count);
        self::assertStringContainsString('webhook endpoint unavailable', (string) $row->failure_message);
        self::assertContains(\Init\Commerce\Order\Sagas\Events\WebhookDeadLettered::class, $eventTypes);
    }
}
