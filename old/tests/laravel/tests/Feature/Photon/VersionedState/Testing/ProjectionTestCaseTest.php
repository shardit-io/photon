<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;
use Init\Photon\VersionedState\Testing\ProjectionTestCase;
use Init\Photon\VersionedState\Testing\SyntheticEventStream;
use RuntimeException;
use Tests\Feature\Photon\VersionedState\Fixtures\BoomingProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\ProjectionListRow;
use Tests\TestCase;

final class ProjectionTestCaseTest extends TestCase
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

    public function test_projects_create_then_rename(): void
    {
        $id = (string) Str::uuid7();
        $stream = SyntheticEventStream::for('profile', $id)
            ->append(new ProfileCreated(profileId: $id, name: 'Alice'))
            ->append(new ProfileRenamed(profileId: $id, name: 'Bob'))
            ->build();

        $this->project(new ProfileListProjector, $stream->stream());

        $this->assertDatabaseHas('projection_list_rows', ['profile_id' => $id, 'name' => 'Bob']);
    }

    public function test_accepts_plain_iterable_of_events(): void
    {
        $id = (string) Str::uuid7();

        $this->project(
            new ProfileListProjector,
            [new ProfileCreated(profileId: $id, name: 'Carol')],
        );

        $this->assertDatabaseHas('projection_list_rows', ['profile_id' => $id, 'name' => 'Carol']);
    }

    public function test_projector_apply_exception_propagates(): void
    {
        $id = (string) Str::uuid7();

        $this->expectException(RuntimeException::class);

        $this->project(new BoomingProjector, [new ProfileCreated(profileId: $id, name: 'Boom')]);
    }

    public function test_empty_stream_is_noop(): void
    {
        $id = (string) Str::uuid7();
        $stream = SyntheticEventStream::for('profile', $id)->build();

        $this->project(new ProfileListProjector, $stream->stream());

        $this->assertDatabaseMissing('projection_list_rows', ['profile_id' => $id]);
    }

    public function test_projection_test_case_symbol_exists(): void
    {
        $this->assertTrue(
            class_exists(ProjectionTestCase::class),
            'Init\\Photon\\VersionedState\\Testing\\ProjectionTestCase must be present in the foundation pkg.',
        );
    }
}
