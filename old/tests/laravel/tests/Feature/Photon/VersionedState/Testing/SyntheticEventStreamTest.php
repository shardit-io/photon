<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use DateTimeImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;
use Init\Photon\VersionedState\Testing\SyntheticEventEnvelope;
use Init\Photon\VersionedState\Testing\SyntheticEventStream;
use Init\Photon\VersionedState\Testing\TestClock;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\TestCase;

/**
 * Self-test for the synthetic event-stream fixture builder. Exercises the
 * HydratedStream wire shape consumed by both AggregateTestCase and
 * ProjectionTestCase, plus the TestClock time-mock helper that controls
 * effective_at / recorded_at on emitted envelopes.
 */
final class SyntheticEventStreamTest extends TestCase
{
    use InteractsWithProjection;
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

    public function test_builder_produces_hydrated_stream_consumable_by_projector(): void
    {
        $id = (string) Str::uuid7();
        $stream = SyntheticEventStream::for('profile', $id)
            ->append(new ProfileCreated(profileId: $id, name: 'Alice'))
            ->append(new ProfileRenamed(profileId: $id, name: 'Bob'))
            ->build();

        $this->assertInstanceOf(HydratedStream::class, $stream->stream());

        $this->project(new ProfileListProjector, $stream->stream());

        $this->assertDatabaseHas('projection_list_rows', ['profile_id' => $id, 'name' => 'Bob']);
    }

    public function test_envelopes_carry_per_event_version_and_default_timestamps_from_clock(): void
    {
        $clock = TestClock::freeze('2026-05-04T12:00:00Z');

        try {
            $id = (string) Str::uuid7();
            $stream = SyntheticEventStream::for('profile', $id)
                ->append(new ProfileCreated(profileId: $id, name: 'Alice'))
                ->append(
                    new ProfileRenamed(profileId: $id, name: 'Bob'),
                    effectiveAt: new DateTimeImmutable('2026-05-01T00:00:00Z'),
                )
                ->build();

            $envelopes = $stream->envelopes();
            $this->assertCount(2, $envelopes);
            $this->assertContainsOnlyInstancesOf(SyntheticEventEnvelope::class, $envelopes);

            $this->assertSame(1, $envelopes[0]->version);
            $this->assertSame('2026-05-04T12:00:00+00:00', $envelopes[0]->effectiveAt->format(DATE_ATOM));
            $this->assertSame('2026-05-04T12:00:00+00:00', $envelopes[0]->recordedAt->format(DATE_ATOM));

            $this->assertSame(2, $envelopes[1]->version);
            $this->assertSame('2026-05-01T00:00:00+00:00', $envelopes[1]->effectiveAt->format(DATE_ATOM));
            $this->assertSame('2026-05-04T12:00:00+00:00', $envelopes[1]->recordedAt->format(DATE_ATOM));
        } finally {
            $clock->release();
        }
    }
}
