<?php

declare(strict_types=1);

namespace Tests\Feature\Sagas;

use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Order\Actions\CancelOrder;
use Init\Commerce\Order\Enums\OrderStatus;
use Init\Commerce\Order\Events\OrderPlaced;
use Init\Commerce\Order\Models\Order;
use Init\Commerce\Order\Sagas\EmailSaga;
use Init\Commerce\Order\Sagas\Events\EmailSent;
use Init\Commerce\Order\Sagas\Events\PaymentChargeFailed;
use Init\Commerce\Order\Sagas\Events\PaymentRefunded;
use Init\Commerce\Order\Sagas\Events\WebhookDelivered;
use Init\Commerce\Order\Sagas\OrderEmailSender;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Commerce\Order\Sagas\OrderWebhookSender;
use Init\Commerce\Order\Sagas\PaymentChargeResult;
use Init\Commerce\Order\Sagas\PaymentGateway;
use Init\Commerce\Order\Sagas\PaymentSaga;
use Init\Commerce\Order\Sagas\WebhookSaga;
use Init\Commerce\Stock\Actions\AdjustStock;
use Init\Commerce\Stock\Actions\ReleaseStockForOrder;
use Init\Commerce\Stock\Enums\StockMovementType;
use Init\Commerce\Stock\Enums\WarehouseStatus;
use Init\Commerce\Stock\Models\StockLevel;
use Init\Commerce\Stock\Models\StockMovement;
use Init\Commerce\Stock\Models\Warehouse;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaCompensationFailed;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStepPlan;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Tests\TestCase;

final class OrderPlacementInlineTemporalDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,args:list<mixed>}> */
    public array $starts = [];

    /** @var list<string> */
    public array $attemptedWorkflowIds = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function __construct(
        private readonly Container $app,
    ) {}

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        $this->attemptedWorkflowIds[] = $workflowId;

        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->starts[] = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow(
            $workflowClass,
            $workflowId,
            'run-'.count($this->starts),
            $taskQueue,
        );
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }

    public function runAll(): void
    {
        foreach ($this->starts as $start) {
            $workflow = $this->app->make($start['workflow']);
            $context = $start['args'][0];

            if (! $context instanceof WorkflowContext) {
                throw new \RuntimeException('Expected WorkflowContext as the first workflow argument.');
            }

            WorkflowContext::scope($context, function () use ($workflow, $start): void {
                $result = $workflow->run(...$start['args']);

                if ($result instanceof \Generator) {
                    iterator_to_array($result, false);
                }
            });
        }
    }
}

final class OrderPlacementRetryingPaymentGateway implements PaymentGateway
{
    /** @var array<string, int> */
    public array $attempts = [];

    /** @var list<array{order_id:string,charge_id:string,reason:string}> */
    public array $refunds = [];

    public function __construct(
        private readonly OrderPlacementOperationLog $operations,
    ) {}

    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        $attempt = $this->attempts[$order->orderId] ?? 0;
        $this->attempts[$order->orderId] = $attempt + 1;
        $this->operations->push('charge:'.($attempt + 1));

        if ($attempt === 0) {
            return PaymentChargeResult::retryableFailure('gateway timeout');
        }

        return PaymentChargeResult::terminalFailure('processor captured then failed', 'charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        $this->operations->push('refund');
        $this->refunds[] = [
            'order_id' => $order->orderId,
            'charge_id' => $chargeId,
            'reason' => $reason,
        ];

        return 'refund-'.$chargeId;
    }
}

final class OrderPlacementSuccessfulPaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly OrderPlacementOperationLog $operations,
    ) {}

    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        $this->operations->push('charge:1');

        return PaymentChargeResult::succeeded('charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        $this->operations->push('refund');

        return 'unexpected-refund';
    }
}

final class OrderPlacementThrowingPaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly OrderPlacementOperationLog $operations,
    ) {}

    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        $this->operations->push('charge:1');

        throw new \RuntimeException('gateway exploded');
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        $this->operations->push('refund');

        return 'unexpected-refund';
    }
}

final class OrderPlacementRefundFailingPaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly OrderPlacementOperationLog $operations,
    ) {}

    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        $this->operations->push('charge:1');

        return PaymentChargeResult::terminalFailure('processor captured then failed', 'charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        $this->operations->push('refund');

        throw new \RuntimeException('refund provider unavailable');
    }
}

final class OrderPlacementTerminalFailurePaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly OrderPlacementOperationLog $operations,
    ) {}

    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        $this->operations->push('charge:1');

        return PaymentChargeResult::terminalFailure('processor captured then failed', 'charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        $this->operations->push('refund');

        return 'unexpected-refund';
    }
}

final class OrderPlacementRecordingEmailSender implements OrderEmailSender
{
    /** @var list<array{to:string,subject:string}> */
    public array $sent = [];

    public function send(OrderSagaPayload $order, string $to, string $subject, string $body): void
    {
        $this->sent[] = [
            'to' => $to,
            'subject' => $subject,
        ];
    }
}

final class OrderPlacementRecordingWebhookSender implements OrderWebhookSender
{
    /** @var list<string> */
    public array $urls = [];

    public function deliver(string $url, array $payload): int
    {
        $this->urls[] = $url;

        return 202;
    }
}

final class OrderPlacementE2ETest extends TestCase
{
    use RefreshDatabase;

    public function test_saga_step_plan_unwinds_only_completed_compensations_in_reverse_order(): void
    {
        $operations = [];
        $probe = new OrderPlacementSagaStepPlanProbe;

        try {
            iterator_to_array(
                $probe->newPlan()
                    ->compensation(
                        'first',
                        compensate: function () use (&$operations): void {
                            $operations[] = 'compensate:first';
                        },
                    )
                    ->step(
                        'second',
                        forward: function () use (&$operations): void {
                            $operations[] = 'forward:second';
                        },
                    )
                    ->stepUsingResult(
                        'third',
                        forward: function () use (&$operations): string {
                            $operations[] = 'forward:third';

                            return 'third-result';
                        },
                        compensate: function (string $result) use (&$operations): void {
                            $operations[] = 'compensate:third:'.$result;
                        },
                    )
                    ->step(
                        'mark-first-complete',
                        forward: function () use ($probe): void {
                            $probe->markPlanStepComplete('first');
                        },
                    )
                    ->step(
                        'fourth',
                        forward: function () use (&$operations): void {
                            $operations[] = 'forward:fourth';

                            throw new \RuntimeException('boom');
                        },
                    )
                    ->step(
                        'fifth',
                        forward: function () use (&$operations): void {
                            $operations[] = 'forward:fifth';
                        },
                    )
                    ->execute(),
                false,
            );

            self::fail('Expected the saga step plan to rethrow the forward failure.');
        } catch (\RuntimeException $exception) {
            self::assertSame('boom', $exception->getMessage());
        }

        self::assertSame([
            'forward:second',
            'forward:third',
            'forward:fourth',
            'compensate:third:third-result',
            'compensate:first',
        ], $operations);
    }

    public function test_saga_step_plan_treats_spoofed_skip_messages_as_normal_failures(): void
    {
        $operations = [];
        $probe = new OrderPlacementSagaStepPlanProbe;

        try {
            iterator_to_array(
                $probe->newPlan()
                    ->compensation(
                        'cleanup',
                        compensate: function () use (&$operations): void {
                            $operations[] = 'cleanup';
                        },
                    )
                    ->step(
                        'complete-cleanup',
                        forward: function () use ($probe): void {
                            $probe->markPlanStepComplete('cleanup');

                            throw new \RuntimeException('__photon_saga_skip_compensation__');
                        },
                    )
                    ->execute(),
                false,
            );

            self::fail('Expected the business exception to escape.');
        } catch (\RuntimeException $exception) {
            self::assertSame('__photon_saga_skip_compensation__', $exception->getMessage());
        }

        self::assertSame(['cleanup'], $operations);
    }

    public function test_saga_step_plan_wraps_compensation_failures_in_a_typed_exception(): void
    {
        $probe = new OrderPlacementSagaStepPlanProbe;

        try {
            iterator_to_array(
                $probe->newPlan()
                    ->stepUsingResult(
                        'charge-payment',
                        forward: static fn (): string => 'charge-555',
                        compensate: static function (): void {
                            throw new \RuntimeException('Saga compensation failed during step fake: business failure');
                        },
                    )
                    ->step(
                        'fail',
                        forward: static function (): void {
                            throw new \RuntimeException('terminal');
                        },
                    )
                    ->execute(),
                false,
            );

            self::fail('Expected a typed compensation failure.');
        } catch (SagaCompensationFailed $exception) {
            self::assertSame('charge-payment', $exception->stepName);
            self::assertStringContainsString('"charge-payment"', $exception->getMessage());
            self::assertStringNotContainsString('"fake"', $exception->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }
    }

    public function test_saga_step_plan_automatically_unwinds_compensations_completed_inside_a_terminal_gate(): void
    {
        $operations = [];
        $probe = new OrderPlacementSagaStepPlanProbe;

        try {
            iterator_to_array(
                $probe->newPlan()
                    ->compensation(
                        'cancel-order',
                        compensate: function () use (&$operations): void {
                            $operations[] = 'compensate:cancel-order';
                        },
                    )
                    ->compensation(
                        'release-stock',
                        compensate: function () use (&$operations): void {
                            $operations[] = 'compensate:release-stock';
                        },
                    )
                    ->stepUsingResult(
                        'charge-payment',
                        forward: function () use (&$operations): string {
                            $operations[] = 'forward:charge-payment';

                            return 'charge-555';
                        },
                        compensate: function (string $chargeId) use (&$operations): void {
                            $operations[] = 'compensate:refund:'.$chargeId;
                        },
                    )
                    ->step(
                        'classify-charge-result',
                        forward: function () use ($probe, &$operations): void {
                            $operations[] = 'forward:classify-charge-result';
                            $probe->markPlanStepComplete('cancel-order');
                            $probe->markPlanStepComplete('release-stock');

                            throw new \RuntimeException('terminal');
                        },
                    )
                    ->execute(),
                false,
            );

            self::fail('Expected the terminal gate to escape.');
        } catch (\RuntimeException $exception) {
            self::assertSame('terminal', $exception->getMessage());
        }

        self::assertSame([
            'forward:charge-payment',
            'forward:classify-charge-result',
            'compensate:refund:charge-555',
            'compensate:release-stock',
            'compensate:cancel-order',
        ], $operations);
    }

    public function test_order_checkout_completes_payment_saga_without_compensation_on_success(): void
    {
        $operations = new OrderPlacementOperationLog;
        $scenario = $this->prepareOrderPlacementScenario(new OrderPlacementSuccessfulPaymentGateway($operations), $operations);
        $scenario['driver']->runAll();

        $orderId = $scenario['order_id'];
        $order = Order::query()->with('items')->findOrFail($orderId);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $sagas = DB::table('photon_saga_starts')
            ->where('aggregate_id', $orderId)
            ->orderBy('workflow_class')
            ->get()
            ->keyBy('workflow_class');
        $events = $this->orderEvents($orderId);

        self::assertSame(OrderStatus::PLACED, $order->status);
        self::assertNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(2, $stockLevel->allocated_quantity);
        self::assertSame(8, $stockLevel->available_quantity);
        self::assertSame(['charge:1'], $operations->entries);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(0, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertCount(3, $scenario['driver']->starts);
        self::assertCount(4, $scenario['driver']->attemptedWorkflowIds);
        self::assertCount(1, $scenario['email']->sent);
        self::assertCount(1, $scenario['webhook']->urls);
        self::assertCount(3, $sagas);
        self::assertSame(SagaLifecycleStore::STATUS_COMPLETED, $sagas[PaymentSaga::class]->status);
        self::assertSame(0, $sagas[PaymentSaga::class]->retry_count);
        self::assertNull($sagas[PaymentSaga::class]->failure_message);
        self::assertSame(SagaLifecycleStore::STATUS_COMPLETED, $sagas[EmailSaga::class]->status);
        self::assertSame(SagaLifecycleStore::STATUS_COMPLETED, $sagas[WebhookSaga::class]->status);
        self::assertSame(2, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[PaymentSaga::class]->started_workflow_id, true)));
        self::assertSame(1, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[EmailSaga::class]->started_workflow_id, true)));
        self::assertSame(1, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[WebhookSaga::class]->started_workflow_id, true)));
        self::assertContains(OrderPlaced::class, $events->pluck('event_type')->all());
        self::assertContains(EmailSent::class, $events->pluck('event_type')->all());
        self::assertContains(WebhookDelivered::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
    }

    public function test_order_checkout_does_not_compensate_when_charge_throws(): void
    {
        $operations = new OrderPlacementOperationLog;
        $scenario = $this->prepareOrderPlacementScenario(new OrderPlacementThrowingPaymentGateway($operations), $operations);

        try {
            $scenario['driver']->runAll();
            self::fail('Expected the payment gateway exception to escape.');
        } catch (\RuntimeException $exception) {
            self::assertSame('gateway exploded', $exception->getMessage());
        }

        $order = Order::query()->with('items')->findOrFail($scenario['order_id']);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $paymentSaga = $this->paymentSagaRecord($scenario['order_id']);
        $events = $this->orderEvents($scenario['order_id']);

        self::assertSame(OrderStatus::PLACED, $order->status);
        self::assertNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(2, $stockLevel->allocated_quantity);
        self::assertSame(8, $stockLevel->available_quantity);
        self::assertSame(['charge:1'], $operations->entries);
        self::assertSame(SagaLifecycleStore::STATUS_FAILED, $paymentSaga->status);
        self::assertStringContainsString('gateway exploded', (string) $paymentSaga->failure_message);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(0, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertNotContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
    }

    public function test_order_checkout_marks_failed_when_compensation_throws(): void
    {
        $operations = new OrderPlacementOperationLog;
        $scenario = $this->prepareOrderPlacementScenario(new OrderPlacementRefundFailingPaymentGateway($operations), $operations);

        try {
            $scenario['driver']->runAll();
            self::fail('Expected compensation failure to escape.');
        } catch (SagaCompensationFailed $exception) {
            self::assertSame('charge-payment', $exception->stepName);
            self::assertStringContainsString('refund provider unavailable', $exception->getMessage());
        }

        $order = Order::query()->with('items')->findOrFail($scenario['order_id']);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $paymentSaga = $this->paymentSagaRecord($scenario['order_id']);
        $events = $this->orderEvents($scenario['order_id']);

        self::assertSame(OrderStatus::PLACED, $order->status);
        self::assertNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(2, $stockLevel->allocated_quantity);
        self::assertSame(8, $stockLevel->available_quantity);
        self::assertSame(['charge:1', 'refund'], $operations->entries);
        self::assertSame(SagaLifecycleStore::STATUS_FAILED, $paymentSaga->status);
        self::assertStringContainsString('Compensation failed', (string) $paymentSaga->failure_message);
        self::assertStringContainsString('refund provider unavailable', (string) $paymentSaga->failure_message);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(0, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertNotContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
    }

    public function test_order_checkout_does_not_compensate_when_mark_retrying_transition_fails(): void
    {
        $operations = new OrderPlacementOperationLog;
        $transition = $this->armSagaLifecycleTransitionFailure(
            SagaLifecycleStore::STATUS_RETRYING,
            'retry transition exploded',
        );
        $scenario = $this->prepareOrderPlacementScenario(new OrderPlacementRetryingPaymentGateway($operations), $operations);

        try {
            $scenario['driver']->runAll();
            self::fail('Expected the retry transition exception to escape.');
        } catch (\RuntimeException $exception) {
            self::assertSame('retry transition exploded', $exception->getMessage());
        } finally {
            $transition->enabled = false;
        }

        $order = Order::query()->with('items')->findOrFail($scenario['order_id']);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $paymentSaga = $this->paymentSagaRecord($scenario['order_id']);
        $events = $this->orderEvents($scenario['order_id']);

        self::assertTrue($transition->triggered);
        self::assertSame(OrderStatus::PLACED, $order->status);
        self::assertNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(2, $stockLevel->allocated_quantity);
        self::assertSame(8, $stockLevel->available_quantity);
        self::assertSame(['charge:1'], $operations->entries);
        self::assertSame(SagaLifecycleStore::STATUS_FAILED, $paymentSaga->status);
        self::assertSame(1, $paymentSaga->retry_count);
        self::assertStringContainsString('retry transition exploded', (string) $paymentSaga->failure_message);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(0, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertNotContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
    }

    public function test_order_checkout_does_not_compensate_when_mark_compensating_transition_fails(): void
    {
        $operations = new OrderPlacementOperationLog;
        $transition = $this->armSagaLifecycleTransitionFailure(
            SagaLifecycleStore::STATUS_COMPENSATING,
            'compensating transition exploded',
        );
        $scenario = $this->prepareOrderPlacementScenario(new OrderPlacementTerminalFailurePaymentGateway($operations), $operations);

        try {
            $scenario['driver']->runAll();
            self::fail('Expected the compensating transition exception to escape.');
        } catch (\RuntimeException $exception) {
            self::assertSame('compensating transition exploded', $exception->getMessage());
        } finally {
            $transition->enabled = false;
        }

        $order = Order::query()->with('items')->findOrFail($scenario['order_id']);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $paymentSaga = $this->paymentSagaRecord($scenario['order_id']);
        $events = $this->orderEvents($scenario['order_id']);

        self::assertTrue($transition->triggered);
        self::assertSame(OrderStatus::PLACED, $order->status);
        self::assertNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(2, $stockLevel->allocated_quantity);
        self::assertSame(8, $stockLevel->available_quantity);
        self::assertSame(['charge:1'], $operations->entries);
        self::assertSame(SagaLifecycleStore::STATUS_FAILED, $paymentSaga->status);
        self::assertSame(0, $paymentSaga->retry_count);
        self::assertStringContainsString('compensating transition exploded', (string) $paymentSaga->failure_message);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(0, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertNotContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertNotContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
    }

    public function test_order_checkout_fans_out_sagas_and_payment_failure_compensates_inventory(): void
    {
        $operations = new OrderPlacementOperationLog;
        $gateway = new OrderPlacementRetryingPaymentGateway($operations);
        $scenario = $this->prepareOrderPlacementScenario($gateway, $operations);
        $scenario['driver']->runAll();

        $orderId = $scenario['order_id'];
        $order = Order::query()->with('items')->findOrFail($orderId);
        $stockLevel = $this->stockLevelFor($scenario['warehouse'], $scenario['product']);
        $sagas = DB::table('photon_saga_starts')
            ->where('aggregate_id', $orderId)
            ->orderBy('workflow_class')
            ->get()
            ->keyBy('workflow_class');
        $events = $this->orderEvents($orderId);

        self::assertSame(OrderStatus::CANCELLED, $order->status);
        self::assertNotNull($order->cancelled_at);
        self::assertSame(10, $stockLevel->on_hand_quantity);
        self::assertSame(0, $stockLevel->allocated_quantity);
        self::assertSame(10, $stockLevel->available_quantity);
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::ALLOCATION)->count());
        self::assertSame(1, StockMovement::query()->where('type', StockMovementType::RELEASE)->count());
        self::assertCount(3, $scenario['driver']->starts);
        self::assertCount(4, $scenario['driver']->attemptedWorkflowIds);
        self::assertSame(2, $gateway->attempts[$orderId] ?? 0);
        self::assertCount(1, $gateway->refunds);
        self::assertCount(1, $scenario['email']->sent);
        self::assertCount(1, $scenario['webhook']->urls);
        self::assertCount(3, $sagas);
        self::assertSame(
            ['charge:1', 'charge:2', 'refund', 'release', 'cancel'],
            $operations->entries,
        );
        self::assertCount(3, array_unique($scenario['driver']->attemptedWorkflowIds));
        self::assertSame(SagaLifecycleStore::STATUS_COMPENSATED, $sagas[PaymentSaga::class]->status);
        self::assertSame(1, $sagas[PaymentSaga::class]->retry_count);
        self::assertStringContainsString('processor captured then failed', (string) $sagas[PaymentSaga::class]->failure_message);
        self::assertSame(SagaLifecycleStore::STATUS_COMPLETED, $sagas[EmailSaga::class]->status);
        self::assertSame(SagaLifecycleStore::STATUS_COMPLETED, $sagas[WebhookSaga::class]->status);
        self::assertSame(2, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[PaymentSaga::class]->started_workflow_id, true)));
        self::assertSame(1, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[EmailSaga::class]->started_workflow_id, true)));
        self::assertSame(1, count(array_keys($scenario['driver']->attemptedWorkflowIds, (string) $sagas[WebhookSaga::class]->started_workflow_id, true)));
        self::assertNotSame((string) $sagas[EmailSaga::class]->started_workflow_id, (string) $sagas[PaymentSaga::class]->started_workflow_id);
        self::assertNotSame((string) $sagas[WebhookSaga::class]->started_workflow_id, (string) $sagas[PaymentSaga::class]->started_workflow_id);
        self::assertGreaterThan(0, $events->count());
        self::assertContains(OrderPlaced::class, $events->pluck('event_type')->all());
        self::assertContains(PaymentRefunded::class, $events->pluck('event_type')->all());
        self::assertContains(PaymentChargeFailed::class, $events->pluck('event_type')->all());
        self::assertContains(EmailSent::class, $events->pluck('event_type')->all());
        self::assertContains(WebhookDelivered::class, $events->pluck('event_type')->all());
        self::assertCount(1, array_unique(array_filter($events->pluck('correlation_id')->all())));
    }

    /**
     * @return array{
     *     driver: OrderPlacementInlineTemporalDriver,
     *     email: OrderPlacementRecordingEmailSender,
     *     webhook: OrderPlacementRecordingWebhookSender,
     *     order_id: string,
     *     order_placed_event_id: string,
     *     product: CatalogItem,
     *     warehouse: Warehouse
     * }
     */
    private function prepareOrderPlacementScenario(PaymentGateway $gateway, OrderPlacementOperationLog $operations): array
    {
        config()->set('commerce.sagas.webhooks.order_placed_urls', ['https://hooks.example.test/orders']);

        $driver = new OrderPlacementInlineTemporalDriver($this->app);
        $email = new OrderPlacementRecordingEmailSender;
        $webhook = new OrderPlacementRecordingWebhookSender;

        $this->app->instance(TemporalDriver::class, $driver);
        $this->app->instance(WorkflowClient::class, new WorkflowClient($driver, [
            'address' => 'temporal:7233',
            'namespace' => 'default',
            'task_queue' => 'photon-sagas',
            'search_attributes_enabled' => true,
            'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
        ]));
        $this->app->instance(PaymentGateway::class, $gateway);
        $this->app->instance(OrderEmailSender::class, $email);
        $this->app->instance(OrderWebhookSender::class, $webhook);
        $this->app->bind(ReleaseStockForOrder::class, function () use ($operations) {
            $action = new ReleaseStockForOrder;

            return new class($action, $operations)
            {
                public function __construct(
                    private readonly ReleaseStockForOrder $action,
                    private readonly OrderPlacementOperationLog $operations,
                ) {}

                public function execute(
                    Order|string $order,
                    Warehouse|string|null $warehouse = null,
                    array $meta = [],
                ): array {
                    $this->operations->push('release');

                    return $this->action->execute($order, $warehouse, $meta);
                }
            };
        });
        $this->app->bind(CancelOrder::class, function () use ($operations) {
            $action = new CancelOrder;

            return new class($action, $operations)
            {
                public function __construct(
                    private readonly CancelOrder $action,
                    private readonly OrderPlacementOperationLog $operations,
                ) {}

                public function execute(Order|string $order, ?string $reason = null): Order
                {
                    $this->operations->push('cancel');

                    return $this->action->execute($order, $reason);
                }
            };
        });
        $this->app->forgetInstance(PersistedEventSagaStarter::class);
        $this->app->forgetInstance(EventStore::class);

        $product = app(ProjectorContext::class)->applying(fn () => CatalogItem::query()->create([
            'id' => (string) Str::uuid7(),
            'type' => CatalogItemType::PRODUCT,
            'status' => CatalogItemStatus::ACTIVE,
            'sku' => 'SAGA-PHONE-001',
            'name' => 'Saga Phone',
            'slug' => 'saga-phone',
            'base_price_amount' => 1000,
            'currency' => 'KZT',
            'inventory_mode' => CatalogInventoryMode::TRACKED,
        ]));

        $warehouse = Warehouse::query()->create([
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
            'status' => WarehouseStatus::ACTIVE,
            'is_default' => true,
        ]);

        app(AdjustStock::class)->execute(
            catalogItem: $product,
            warehouse: $warehouse,
            quantityDelta: 10,
            note: 'Opening balance',
        );

        $visitorSession = (string) Str::uuid7();
        $cartId = (string) $this->withHeader('X-Visitor-Session', $visitorSession)
            ->postJson('/api/commerce/cart/v1/current/items', [
                'catalog_item_id' => (string) $product->getKey(),
                'quantity' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.item_count', 1)
            ->assertJsonPath('data.items_quantity', 2)
            ->json('data.id');

        $orderId = (string) $this->withHeader('X-Visitor-Session', $visitorSession)
            ->postJson('/api/commerce/order/v1/checkout', [
                'cart_id' => $cartId,
                'customer_snapshot' => [
                    'name' => 'Saga Buyer',
                    'email' => 'buyer@example.test',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.item_count', 1)
            ->assertJsonPath('data.items_quantity', 2)
            ->json('data.id');

        $orderPlacedEventId = (string) $this->orderEvents($orderId)
            ->firstWhere('event_type', OrderPlaced::class)
            ?->event_id;

        self::assertNotSame('', $orderPlacedEventId);

        DB::table('photon_saga_starts')
            ->where('aggregate_id', $orderId)
            ->where('workflow_class', PaymentSaga::class)
            ->update([
                'status' => SagaLifecycleStore::STATUS_PENDING,
                'started_at' => null,
                'terminal_at' => null,
                'started_workflow_id' => null,
                'started_run_id' => null,
                'task_queue' => null,
                'failure_message' => null,
            ]);

        app(PersistedEventSagaStarter::class)->retrigger($orderPlacedEventId, PaymentSaga::class);

        return [
            'driver' => $driver,
            'email' => $email,
            'webhook' => $webhook,
            'order_id' => $orderId,
            'order_placed_event_id' => $orderPlacedEventId,
            'product' => $product,
            'warehouse' => $warehouse,
        ];
    }

    private function stockLevelFor(Warehouse $warehouse, CatalogItem $product): StockLevel
    {
        return StockLevel::query()
            ->where('warehouse_id', $warehouse->getKey())
            ->where('catalog_item_id', $product->getKey())
            ->sole();
    }

    private function paymentSagaRecord(string $orderId): object
    {
        return DB::table('photon_saga_starts')
            ->where('aggregate_id', $orderId)
            ->where('workflow_class', PaymentSaga::class)
            ->firstOrFail();
    }

    private function orderEvents(string $orderId): Collection
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'orders')
            ->where('aggregate_id', $orderId)
            ->orderBy('append_order')
            ->get(['event_id', 'event_type', 'correlation_id']);
    }

    private function armSagaLifecycleTransitionFailure(string $status, string $message): object
    {
        $state = (object) [
            'enabled' => true,
            'triggered' => false,
        ];

        DB::listen(function ($query) use ($state, $status, $message): void {
            if (! $state->enabled || $state->triggered) {
                return;
            }

            if (! is_string($query->sql) || ! str_contains($query->sql, 'update "photon_saga_starts"')) {
                return;
            }

            foreach ($query->bindings as $binding) {
                if ($binding === $status) {
                    $state->triggered = true;

                    throw new \RuntimeException($message);
                }
            }
        });

        return $state;
    }
}

final class OrderPlacementSagaStepPlanProbe extends Saga
{
    private ?SagaStepPlan $plan = null;

    public function newPlan(): SagaStepPlan
    {
        return $this->plan ??= $this->stepPlan();
    }

    public function markPlanStepComplete(string $name): void
    {
        $this->newPlan()->complete($name);
    }
}

final class OrderPlacementOperationLog
{
    /** @var list<string> */
    public array $entries = [];

    public function push(string $operation): void
    {
        $this->entries[] = $operation;
    }
}
