<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Init\Photon\VersionedState\Testing\Concerns\AssertsUpcasterHops;
use PHPUnit\Framework\TestCase;

/**
 * Pest base for asserting a single Upcaster hop.
 *
 *     uses(\Init\Photon\VersionedState\Testing\UpcasterTestCase::class);
 *
 *     it('renames name -> displayName', function () {
 *         $this->assertUpcasts(
 *             upcaster: new ProfileV1ToV2Upcaster(),
 *             fromVersion: 1,
 *             input: ['name' => 'Ada'],
 *             expected: ['displayName' => 'Ada'],
 *         );
 *     });
 *
 * Pure assertion helper; no Laravel container required. Behavior lives in
 * {@see AssertsUpcasterHops} so it can also be mixed into a project's own
 * Laravel-bootstrapped TestCase via Pest `uses()`.
 */
abstract class UpcasterTestCase extends TestCase
{
    use AssertsUpcasterHops;
}
