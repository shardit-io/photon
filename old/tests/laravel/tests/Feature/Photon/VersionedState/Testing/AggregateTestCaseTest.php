<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Testing\AggregateTestCase;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithAggregate;
use RuntimeException;
use Tests\Feature\Photon\VersionedState\Fixtures\BoomingHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfile;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfileHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\RenameProfile;
use Tests\Feature\Photon\VersionedState\Fixtures\RenameProfileHandler;
use Tests\TestCase;

/**
 * Self-test for {@see AggregateTestCase}: drives the Given/When/Then DSL
 * over the real EventStore + CommandBus on pgsql against the existing
 * ProfileAggregate fixture family.
 *
 * Mixes {@see InteractsWithAggregate} into the app's `Tests\TestCase` so
 * the existing Laravel bootstrap (pgsql config, migrations) carries
 * through — the foundation `AggregateTestCase` itself uses the same trait,
 * so this exercises the same DSL surface.
 */
final class AggregateTestCaseTest extends TestCase
{
    use InteractsWithAggregate;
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

        /** @var CommandBus $bus */
        $bus = $this->app->make(CommandBus::class);
        $bus->register(CreateProfile::class, CreateProfileHandler::class);
        $bus->register(RenameProfile::class, RenameProfileHandler::class);
    }

    public function test_create_profile_emits_profile_created(): void
    {
        $id = (string) Str::uuid7();

        $this->forAggregate($id)
            ->given([])
            ->when(new CreateProfile(profileId: $id, name: 'Alice'))
            ->then([new ProfileCreated(profileId: $id, name: 'Alice')]);
    }

    public function test_rename_after_create_emits_only_renamed(): void
    {
        $id = (string) Str::uuid7();

        $this->forAggregate($id)
            ->given([new ProfileCreated(profileId: $id, name: 'Alice')])
            ->when(new RenameProfile(profileId: $id, name: 'Bob'))
            ->then([new ProfileRenamed(profileId: $id, name: 'Bob')]);
    }

    public function test_stale_expected_version_throws_concurrency(): void
    {
        $id = (string) Str::uuid7();

        $this->forAggregate($id)
            ->given([new ProfileCreated(profileId: $id, name: 'Alice')])
            ->whenAppendingAtVersion(0, [new ProfileRenamed(profileId: $id, name: 'Bob')])
            ->thenThrows(ConcurrencyException::class);
    }

    public function test_handler_exception_bubbles_via_thenThrows(): void
    {
        /** @var CommandBus $bus */
        $bus = $this->app->make(CommandBus::class);
        $bus->register(CreateProfile::class, BoomingHandler::class);

        $id = (string) Str::uuid7();

        $this->forAggregate($id)
            ->given([])
            ->when(new CreateProfile(profileId: $id, name: 'Boom'))
            ->thenThrows(RuntimeException::class);
    }

    public function test_aggregate_test_case_symbol_exists(): void
    {
        $this->assertTrue(
            class_exists(AggregateTestCase::class),
            'Init\\Photon\\VersionedState\\Testing\\AggregateTestCase must be present in the foundation pkg.',
        );
    }
}
