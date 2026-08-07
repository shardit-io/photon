<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithReplay;
use Init\Photon\VersionedState\Testing\ReplayTestCase;
use PDOException;
use Tests\Feature\Photon\VersionedState\Fixtures\IdempotentProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\ProjectionListRow;
use Tests\TestCase;

/**
 * Self-test for {@see ReplayTestCase}: drives the replay DSL against the
 * live EventStore on pgsql and asserts both the idempotent (h-1) and
 * non-idempotent (e-1) replay paths.
 *
 * Mixes the foundation traits into the app's `Tests\TestCase` so the
 * existing pgsql bootstrap carries through — same pattern as the sibling
 * AggregateTestCaseTest / ProjectionTestCaseTest.
 */
final class ReplayTestCaseTest extends TestCase
{
    use InteractsWithProjection;
    use InteractsWithReplay;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('projection_list_rows', function (Blueprint $table): void {
            $table->uuid('profile_id')->primary();
            $table->string('name');
        });

        /** @var EventTypeRegistry $types */
        $types = $this->app->make(EventTypeRegistry::class);
        $types->register(ProfileCreated::class);
        $types->register(ProfileRenamed::class);
    }

    public function test_idempotent_projector_replay_converges_with_forward_pass(): void
    {
        $id = (string) Str::uuid7();
        $this->seedStream($id, [
            new ProfileCreated(profileId: $id, name: 'Alice'),
            new ProfileRenamed(profileId: $id, name: 'Alicia'),
        ]);

        $projector = new IdempotentProfileListProjector;

        // Forward pass — populate the read model from history.
        $this->project($projector, $this->loadStream($id));

        $snapshot = fn () => ProjectionListRow::query()
            ->orderBy('profile_id')
            ->get(['profile_id', 'name'])
            ->toArray();

        // Replay over the live state (no truncate) — idempotent projector
        // must not change the read model.
        $this->replay(
            'profile',
            $id,
            $projector,
            captureState: $snapshot,
        )
            ->assertReplayedAtLeast(2)
            ->assertConvergesWithForwardPass();

        // Same projector, but this time blue-green rebuild via truncate.
        $this->replay(
            'profile',
            $id,
            $projector,
            captureState: $snapshot,
            resetProjection: fn () => app(ProjectorContext::class)->applying(
                fn () => ProjectionListRow::query()->delete()
            ),
        )
            ->assertReplayedAtLeast(2)
            ->assertIdempotent();
    }

    public function test_non_idempotent_projector_replay_surfaces_failure(): void
    {
        $id = (string) Str::uuid7();
        $this->seedStream($id, [new ProfileCreated(profileId: $id, name: 'Alice')]);

        $projector = new ProfileListProjector;

        // Forward pass populates the row via ::create().
        $this->project($projector, $this->loadStream($id));

        $this->expectException(PDOException::class);

        $this->replay(
            'profile',
            $id,
            $projector,
            captureState: fn () => ProjectionListRow::query()->get()->toArray(),
        );
    }

    public function test_replay_runs_inside_replay_context_scope(): void
    {
        $id = (string) Str::uuid7();
        $this->seedStream($id, [new ProfileCreated(profileId: $id, name: 'Alice')]);

        $observed = false;
        $probe = new class($observed) extends Projector
        {
            public function __construct(private bool &$observed) {}

            public function applyProfileCreated(ProfileCreated $event): void
            {
                $this->observed = app(ReplayContext::class)->isReplaying();
            }
        };

        $this->replay(
            'profile',
            $id,
            $probe,
            captureState: fn () => null,
        );

        $this->assertTrue(
            $observed,
            'Replay loop must execute inside a ReplayContext::replaying() scope so projectors observe isReplaying()=true.',
        );

        $this->assertFalse(
            app(ReplayContext::class)->isReplaying(),
            'ReplayContext::replaying() must release the scope after the replay completes.',
        );
    }

    public function test_replay_test_case_symbol_exists(): void
    {
        $this->assertTrue(
            class_exists(ReplayTestCase::class),
            'Init\\Photon\\VersionedState\\Testing\\ReplayTestCase must be present in the foundation pkg.',
        );
    }

    /**
     * @param  iterable<\Init\Photon\VersionedState\Event>  $events
     */
    private function seedStream(string $id, iterable $events): void
    {
        /** @var EventStore $store */
        $store = $this->app->make(EventStore::class);

        foreach ($events as $event) {
            $store->append($event, 'profile', $id, expectedAggregateVersion: null, context: new AppendContext);
        }
    }

    /**
     * @return iterable<\Init\Photon\VersionedState\Event>
     */
    private function loadStream(string $id): iterable
    {
        /** @var EventStore $store */
        $store = $this->app->make(EventStore::class);

        return $store->loadStream('profile', $id);
    }
}
