<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithCorrections;
use Init\Photon\VersionedState\Testing\CorrectionTestCase;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameDeeplyCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\SnapshottableProfileAggregate;
use Tests\TestCase;

/**
 * Self-test for {@see CorrectionTestCase}: drives the correction-chain DSL
 * over the live EventStore on pgsql. Verifies latest-correction-wins on
 * aggregate replay, supersession of prior values, parallel-form non-collision
 * (no ConcurrencyException for two CorrectionEvents at the same expected
 * aggregate version), and that a stale plain (non-correction) event still
 * raises ConcurrencyException after a correction was appended.
 */
final class CorrectionTestCaseTest extends TestCase
{
    use InteractsWithCorrections;
    use RefreshDatabase;

    protected function aggregateType(): string
    {
        return 'profile';
    }

    protected function setUp(): void
    {
        parent::setUp();

        /** @var EventTypeRegistry $types */
        $types = $this->app->make(EventTypeRegistry::class);
        $types->register(ProfileCreated::class);
        $types->register(ProfileRenamed::class);
        $types->register(ProfileNameCorrected::class);
        $types->register(ProfileNameDeeplyCorrected::class);
    }

    public function test_latest_correction_wins_and_supersedes_prior_values(): void
    {
        $id = (string) Str::uuid7();

        $this->givenAggregate(SnapshottableProfileAggregate::class, $id, [
                new ProfileCreated(profileId: $id, name: 'Bob'),
            ], aggregateType: 'profile')
            ->whenCorrected(
                new ProfileNameCorrected(name: 'Alice'),
                new ProfileNameDeeplyCorrected(name: 'Alicia'),
            )
            ->thenLatestCorrectionWins(field: 'name', expected: 'Alicia')
            ->thenSupersededVersionsHidden(field: 'name', forbiddenValues: ['Bob', 'Alice'])
            ->thenAppendHistoryContains(3);
    }

    public function test_parallel_form_corrections_do_not_collide(): void
    {
        $id = (string) Str::uuid7();

        $this->givenAggregate(SnapshottableProfileAggregate::class, $id, [
                new ProfileCreated(profileId: $id, name: 'Bob'),
            ], aggregateType: 'profile')
            ->whenCorrectedInParallel(
                new ProfileNameCorrected(name: 'Robert'),
                new ProfileNameDeeplyCorrected(name: 'Bobby'),
            )
            ->assertNoConcurrencyExceptionRaised()
            ->thenAppendHistoryContains(3);
    }

    public function test_stale_non_correction_after_correction_throws_concurrency(): void
    {
        $id = (string) Str::uuid7();

        $this->givenAggregate(SnapshottableProfileAggregate::class, $id, [
                new ProfileCreated(profileId: $id, name: 'Bob'),
            ], aggregateType: 'profile')
            ->whenCorrected(new ProfileNameCorrected(name: 'Alice'))
            ->whenAppendingNonCorrection(
                new ProfileRenamed(profileId: $id, name: 'Carol'),
                expectedAggregateVersion: 0,
            )
            ->thenThrowsConcurrencyException();
    }

    public function test_correction_test_case_symbol_exists(): void
    {
        $this->assertTrue(
            class_exists(CorrectionTestCase::class),
            'Init\\Photon\\VersionedState\\Testing\\CorrectionTestCase must be present in the foundation pkg.',
        );
    }
}
