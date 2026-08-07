<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\TestCase;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithAggregate;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithCorrections;

/**
 * Pest base for correction-chain tests over a single aggregate.
 *
 * Composes {@see InteractsWithCorrections} (correction DSL) and
 * {@see InteractsWithAggregate} (clock + raw Given/When/Then DSL) so a single
 * test can mix correction-specific assertions with the existing aggregate
 * scenario builder. Behavior lives in the traits — the same DSL is mixable
 * into a project's own Laravel-bootstrapped TestCase via Pest `uses()`.
 */
abstract class CorrectionTestCase extends TestCase
{
    use InteractsWithAggregate;
    use InteractsWithCorrections;

    protected function tearDown(): void
    {
        $this->releaseAggregateScenarioClock();
        parent::tearDown();
    }
}
