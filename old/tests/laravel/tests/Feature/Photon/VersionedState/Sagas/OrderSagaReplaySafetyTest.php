<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Sagas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Init\Commerce\Order\Events\OrderPlaced;
use Init\Commerce\Order\Sagas\EmailSaga;
use Init\Commerce\Order\Sagas\OrderEmailSender;
use Init\Commerce\Order\Sagas\OrderSagaPayload;
use Init\Commerce\Order\Sagas\OrderWebhookSender;
use Init\Commerce\Order\Sagas\PaymentChargeResult;
use Init\Commerce\Order\Sagas\PaymentGateway;
use Init\Commerce\Order\Sagas\PaymentSaga;
use Init\Commerce\Order\Sagas\WebhookSaga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithWorkflow;
use Tests\TestCase;

final class ReplaySafePaymentGateway implements PaymentGateway
{
    public function charge(OrderSagaPayload $order): PaymentChargeResult
    {
        return PaymentChargeResult::succeeded('charge-'.$order->orderId);
    }

    public function refund(OrderSagaPayload $order, string $chargeId, string $reason): string
    {
        return 'refund-'.$chargeId;
    }
}

final class ReplaySafeOrderEmailSender implements OrderEmailSender
{
    public function send(OrderSagaPayload $order, string $to, string $subject, string $body): void {}
}

final class ReplaySafeOrderWebhookSender implements OrderWebhookSender
{
    public function deliver(string $url, array $payload): int
    {
        return 202;
    }
}

final class OrderSagaReplaySafetyTest extends TestCase
{
    use InteractsWithWorkflow;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(PaymentGateway::class, new ReplaySafePaymentGateway);
        $this->app->instance(OrderEmailSender::class, new ReplaySafeOrderEmailSender);
        $this->app->instance(OrderWebhookSender::class, new ReplaySafeOrderWebhookSender);
    }

    protected function tearDown(): void
    {
        $this->releaseWorkflowScenario();
        parent::tearDown();
    }

    public function test_payment_saga_has_no_side_effects_during_replay(): void
    {
        $context = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7());

        $run = $this->withWorkflowContext($context)
            ->runWorkflow(
                PaymentSaga::class,
                fn (PaymentSaga $workflow) => $workflow->run(
                    $context,
                    $this->startPayload('order-payment', ['buyer@example.test'], ['https://hooks.example.test/payment']),
                ),
            );

        $this->assertInstanceOf(\Generator::class, $run->returnValue());
        $this->assertNoSideEffectsDuringReplay($run);
    }

    public function test_email_saga_has_no_side_effects_during_replay(): void
    {
        $context = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7());

        $run = $this->withWorkflowContext($context)
            ->runWorkflow(
                EmailSaga::class,
                fn (EmailSaga $workflow) => $workflow->run(
                    $context,
                    $this->startPayload('order-email', ['buyer@example.test']),
                ),
            );

        $this->assertInstanceOf(\Generator::class, $run->returnValue());
        $this->assertNoSideEffectsDuringReplay($run);
    }

    public function test_webhook_saga_has_no_side_effects_during_replay(): void
    {
        $context = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7());

        $run = $this->withWorkflowContext($context)
            ->runWorkflow(
                WebhookSaga::class,
                fn (WebhookSaga $workflow) => $workflow->run(
                    $context,
                    $this->startPayload('order-webhook', ['buyer@example.test'], ['https://hooks.example.test/order']),
                ),
            );

        $this->assertInstanceOf(\Generator::class, $run->returnValue());
        $this->assertNoSideEffectsDuringReplay($run);
    }

    /**
     * @param  list<string>  $emails
     * @param  list<string>  $webhookUrls
     */
    private function startPayload(string $orderId, array $emails, array $webhookUrls = []): SagaStart
    {
        $email = $emails[0] ?? null;

        return new SagaStart(
            new OrderPlaced(
                orderId: $orderId,
                orderNumber: 'ORD-'.strtoupper(substr(str_replace('-', '', $orderId), 0, 8)),
                currency: 'KZT',
                totalAmount: '3000.00',
                customerSnapshot: array_filter([
                    'email' => $email,
                ]),
                webhookUrls: $webhookUrls,
            ),
            'orders',
            $orderId,
            1,
        );
    }
}
