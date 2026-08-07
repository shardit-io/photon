<?php

declare(strict_types=1);

namespace Tests\Feature\Sagas;

use Tests\Support\IsolatedJsonScriptRunner;
use Tests\TestCase;

final class SagaStepPlanBenchmarkTest extends TestCase
{
    public function test_benchmark_harness_reports_green_saga_runtime_paths(): void
    {
        $payload = IsolatedJsonScriptRunner::run(
            'tests/Support/Benchmarks/saga_step_plan_benchmark.php',
        );

        self::assertTrue($payload['overall_passed']);
        self::assertSame(4000, $payload['benchmark_iterations']);
        self::assertSame(0.05, $payload['max_ms_per_op']);
        self::assertSame([
            'payment_success',
            'payment_retry_like',
            'payment_terminal_compensation',
            'payment_compensation_failure',
        ], array_column($payload['scenarios'], 'name'));

        foreach ($payload['scenarios'] as $scenario) {
            self::assertTrue($scenario['passed'], sprintf(
                'Scenario %s exceeded its performance ceiling.',
                $scenario['name'],
            ));
            self::assertLessThanOrEqual($payload['max_ms_per_op'], $scenario['ms_per_op']);
        }
    }
}
