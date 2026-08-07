<?php

declare(strict_types=1);

require dirname(__DIR__, 3).'/vendor/autoload.php';

use Init\Commerce\Order\Sagas\PaymentChargeResult;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaCompensationFailed;
use Init\Photon\VersionedState\Sagas\SagaStepPlan;

$warmupIterations = max(1, (int) ($_SERVER['PHOTON_SAGA_BENCH_WARMUP'] ?? $_ENV['PHOTON_SAGA_BENCH_WARMUP'] ?? 200));
$iterations = max(1, (int) ($_SERVER['PHOTON_SAGA_BENCH_ITERATIONS'] ?? $_ENV['PHOTON_SAGA_BENCH_ITERATIONS'] ?? 4000));
$maxMillisecondsPerOperation = max(0.001, (float) ($_SERVER['PHOTON_SAGA_BENCH_MAX_MS_PER_OP'] ?? $_ENV['PHOTON_SAGA_BENCH_MAX_MS_PER_OP'] ?? 0.05));

$scenarios = [
    scenario(
        'payment_success',
        $warmupIterations,
        $iterations,
        $maxMillisecondsPerOperation,
        static function (): void {
            $plan = paymentPlan(PaymentChargeResult::succeeded('charge-1'));

            drain($plan->execute());
        },
    ),
    scenario(
        'payment_retry_like',
        $warmupIterations,
        $iterations,
        $maxMillisecondsPerOperation,
        static function (): void {
            $plan = paymentPlan(PaymentChargeResult::retryableFailure('gateway timeout'));

            try {
                drain($plan->execute());
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'retry requested') {
                    throw $exception;
                }
            }
        },
    ),
    scenario(
        'payment_terminal_compensation',
        $warmupIterations,
        $iterations,
        $maxMillisecondsPerOperation,
        static function (): void {
            $plan = paymentPlan(PaymentChargeResult::terminalFailure('processor captured then failed', 'charge-1'));

            try {
                drain($plan->execute());
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'terminal payment failure') {
                    throw $exception;
                }
            }
        },
    ),
    scenario(
        'payment_compensation_failure',
        $warmupIterations,
        $iterations,
        $maxMillisecondsPerOperation,
        static function (): void {
            $plan = paymentPlan(
                PaymentChargeResult::terminalFailure('processor captured then failed', 'charge-1'),
                refundThrows: true,
            );

            try {
                drain($plan->execute());
            } catch (SagaCompensationFailed) {
            }
        },
    ),
];

echo json_encode([
    'warmup_iterations' => $warmupIterations,
    'benchmark_iterations' => $iterations,
    'max_ms_per_op' => $maxMillisecondsPerOperation,
    'overall_passed' => count(array_filter($scenarios, static fn (array $scenario): bool => $scenario['passed'] === false)) === 0,
    'scenarios' => $scenarios,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;

/**
 * @return array{name: string, total_ms: float, ms_per_op: float, max_ms_per_op: float, passed: bool}
 */
function scenario(
    string $name,
    int $warmupIterations,
    int $iterations,
    float $maxMillisecondsPerOperation,
    Closure $callback,
): array {
    measure($callback, $warmupIterations);

    $totalMilliseconds = measure($callback, $iterations);
    $millisecondsPerOperation = $totalMilliseconds / $iterations;

    return [
        'name' => $name,
        'total_ms' => round($totalMilliseconds, 3),
        'ms_per_op' => round($millisecondsPerOperation, 6),
        'max_ms_per_op' => $maxMillisecondsPerOperation,
        'passed' => $millisecondsPerOperation <= $maxMillisecondsPerOperation,
    ];
}

function measure(Closure $callback, int $iterations): float
{
    $startedAt = hrtime(true);

    for ($index = 0; $index < $iterations; $index++) {
        $callback();
    }

    return (hrtime(true) - $startedAt) / 1_000_000;
}

function drain(Generator $generator): void
{
    iterator_to_array($generator, false);
}

function paymentPlan(PaymentChargeResult $chargeResult, bool $refundThrows = false): SagaStepPlan
{
    $probe = new class extends Saga
    {
        public function newPlan(): SagaStepPlan
        {
            return $this->stepPlan();
        }

        public function skip(Throwable $reason): never
        {
            $this->skipCompensation($reason);
        }
    };
    $plan = $probe->newPlan();

    return $plan
        ->compensation(
            'cancel-order',
            static function (): void {},
        )
        ->compensation(
            'release-stock',
            static function (): void {},
        )
        ->stepUsingResult(
            'charge-payment',
            static fn (): PaymentChargeResult => $chargeResult,
            static function () use ($refundThrows): void {
                if ($refundThrows) {
                    throw new RuntimeException('refund provider unavailable');
                }
            },
        )
        ->step(
            'classify-charge-result',
            static function () use ($chargeResult, $plan, $probe): void {
                if ($chargeResult->successful) {
                    return;
                }

                if ($chargeResult->retryable) {
                    $probe->skip(new RuntimeException('retry requested'));
                }

                $plan->complete('cancel-order');
                $plan->complete('release-stock');

                throw new RuntimeException('terminal payment failure');
            },
        );
}
