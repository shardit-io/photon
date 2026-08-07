<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas;

use Generator;
use Init\Commerce\Order\Sagas\Activities\CancelOrderActivity;
use Init\Commerce\Order\Sagas\Activities\ChargePaymentActivity;
use Init\Commerce\Order\Sagas\Activities\RecordPaymentFailureActivity;
use Init\Commerce\Order\Sagas\Activities\RefundPaymentActivity;
use Init\Commerce\Order\Sagas\Activities\ReleaseOrderStockActivity;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaCompensationFailed;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class PaymentSaga extends Saga
{
    public function __construct(
        private readonly ReplayContext $replay,
        private readonly SagaLifecycleStore $lifecycle,
        private readonly ChargePaymentActivity $chargePayment,
        private readonly RefundPaymentActivity $refundPayment,
        private readonly ReleaseOrderStockActivity $releaseOrderStock,
        private readonly CancelOrderActivity $cancelOrder,
        private readonly RecordPaymentFailureActivity $recordPaymentFailure,
    ) {}

    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if ($this->replay->isReplaying()) {
            return;
        }

        $retryCount = 0;
        $maxAttempts = max(1, (int) config('commerce.sagas.payments.max_attempts', 3));

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $attemptState = new class
            {
                public ?PaymentChargeResult $chargeResult = null;

                public ?string $failureMessage = null;
            };
            $compensationReason = function () use ($attemptState): string {
                if (is_string($attemptState->failureMessage) && trim($attemptState->failureMessage) !== '') {
                    return $attemptState->failureMessage;
                }

                return $this->paymentFailureMessage($attemptState->chargeResult);
            };
            $plan = $this->stepPlan();
            $plan
                ->compensation(
                    'cancel-order',
                    function () use ($start, $compensationReason): void {
                        $this->cancelOrder->cancel($start, $compensationReason());
                    },
                )
                ->compensation(
                    'release-stock',
                    function () use ($start, $compensationReason): void {
                        $this->releaseOrderStock->release($start, $compensationReason());
                    },
                )
                ->stepUsingResult(
                    'charge-payment',
                    forward: function () use ($start, $attemptState): PaymentChargeResult {
                        return $attemptState->chargeResult = $this->chargePayment->charge($start);
                    },
                    compensate: function (PaymentChargeResult $result) use ($start, $compensationReason): void {
                        if ($result->chargeId === null) {
                            return;
                        }

                        $this->refundPayment->refund(
                            $start,
                            $result->chargeId,
                            $compensationReason(),
                        );
                    },
                )
                ->step(
                    'classify-charge-result',
                    forward: function () use (
                        $attempt,
                        $maxAttempts,
                        $start,
                        $attemptState,
                        $plan,
                        &$retryCount,
                    ): void {
                        if (! $attemptState->chargeResult instanceof PaymentChargeResult) {
                            throw new \LogicException('Payment charge step completed without a result.');
                        }

                        if ($attemptState->chargeResult->successful) {
                            return;
                        }

                        $attemptState->failureMessage = $this->paymentFailureMessage($attemptState->chargeResult);

                        if ($attemptState->chargeResult->retryable && $attempt < $maxAttempts) {
                            $retryCount++;

                            try {
                                $this->lifecycle->markRetrying(
                                    $start->eventId(),
                                    self::class,
                                    $retryCount,
                                    $attemptState->failureMessage,
                                );
                            } catch (\Throwable $transitionFailure) {
                                $this->skipCompensation($transitionFailure);
                            }

                            $this->skipCompensation(new PaymentSagaRetryRequested($attemptState->failureMessage));
                        }

                        try {
                            $this->lifecycle->markCompensating(
                                $start->eventId(),
                                self::class,
                                $retryCount,
                                $attemptState->failureMessage,
                            );
                        } catch (\Throwable $transitionFailure) {
                            $this->skipCompensation($transitionFailure);
                        }

                        $plan->complete('cancel-order');
                        $plan->complete('release-stock');

                        throw new PaymentSagaTerminalFailure($attemptState->failureMessage);
                    },
                );

            try {
                yield from $plan->execute();

                $this->lifecycle->markCompleted($start->eventId(), self::class, $retryCount);

                return;
            } catch (PaymentSagaRetryRequested) {
                continue;
            } catch (SagaCompensationFailed $exception) {
                $message = $attemptState->failureMessage ?? $this->paymentFailureMessage($attemptState->chargeResult);
                $combined = trim($message.' Compensation failed: '.$exception->getMessage());
                $this->lifecycle->markFailed($start->eventId(), self::class, $retryCount, $combined);

                throw $exception;
            } catch (PaymentSagaTerminalFailure $exception) {
                $message = $attemptState->failureMessage ?? $exception->getMessage();

                try {
                    $this->recordPaymentFailure->record($start, $message, $retryCount);
                    $this->lifecycle->markCompensated($start->eventId(), self::class, $retryCount, $message);
                } catch (\Throwable $recordFailure) {
                    $combined = trim($message.' Compensation failed: '.$recordFailure->getMessage());
                    $this->lifecycle->markFailed($start->eventId(), self::class, $retryCount, $combined);

                    throw $recordFailure;
                }
            } catch (\Throwable $exception) {
                $message = trim($exception->getMessage()) !== ''
                    ? trim($exception->getMessage())
                    : $this->paymentFailureMessage($attemptState->chargeResult);

                $this->lifecycle->markFailed($start->eventId(), self::class, $retryCount, $message);

                throw $exception;
            }

            return;
        }
    }

    private function paymentFailureMessage(?PaymentChargeResult $result): string
    {
        $message = $result?->message;

        return is_string($message) && trim($message) !== ''
            ? trim($message)
            : 'Payment charge failed.';
    }
}

final class PaymentSagaRetryRequested extends \RuntimeException {}

final class PaymentSagaTerminalFailure extends \RuntimeException {}
