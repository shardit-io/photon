<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Profile;
use App\Models\ProfileBranch;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Profiles\Models\WebsiteProfile;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\ProjectorContext;
use Tests\TestCase;

/**
 * Class ProfileTest
 *
 * Verifies the correctness of the App\Models\Profile model, its relationship
 * to the App\Models\ProfileBranch model, and the write-guard behavior enforced
 * by the ReadOnlyProjection trait inside and outside active projector contexts.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Verify that the local Profile subclass extends the core WebsiteProfile class.
     */
    public function test_it_extends_the_correct_base_class(): void
    {
        $model = new Profile();

        $this->assertInstanceOf(WebsiteProfile::class, $model);
    }

    /**
     * Verify that the model targets the correct table.
     */
    public function test_it_uses_the_correct_table(): void
    {
        $model = new Profile();

        $this->assertEquals('photon_profiles', $model->getTable());
    }

    /**
     * Verify that the branches relationship returns a HasMany relation
     * targeting the local App\Models\ProfileBranch subclass.
     */
    public function test_branches_relationship_returns_has_many_pointing_to_profile_branch(): void
    {
        $relation = (new Profile())->branches();

        $this->assertInstanceOf(HasMany::class, $relation);
        $this->assertInstanceOf(ProfileBranch::class, $relation->getRelated());
    }

    /**
     * Verify that lazy loading resolves an Eloquent Collection of the
     * local App\Models\ProfileBranch subclass rather than the base class.
     */
    public function test_it_allows_lazy_loading_profile_branches(): void
    {
        $profileId = '00000000-0000-0000-0000-000000000001';
        $branchId = '00000000-0000-0000-0000-000000000002';

        // Seed the database tables directly to avoid write restrictions in test setup
        DB::table('photon_profiles')->insert([
            'id' => $profileId,
            'key' => 'profile-key-1',
            'name' => 'Main Profile',
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('photon_profile_branches')->insert([
            'id' => $branchId,
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => $profileId,
            'created_from_revision_id' => $profileId,
            'direct_write_policy' => 'allowed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profile = Profile::find($profileId);

        $this->assertNotNull($profile);
        $branches = $profile->branches;

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $branches);
        $this->assertCount(1, $branches);
        $this->assertInstanceOf(ProfileBranch::class, $branches->first());
    }

    /**
     * Verify that eager loading correctly resolves to the local subclass instances.
     */
    public function test_it_allows_eager_loading_profile_branches(): void
    {
        $profileId = '00000000-0000-0000-0000-000000000100';
        $branchId = '00000000-0000-0000-0000-000000000200';

        // Seed the database tables directly
        DB::table('photon_profiles')->insert([
            'id' => $profileId,
            'key' => 'profile-key-2',
            'name' => 'Eager Profile',
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('photon_profile_branches')->insert([
            'id' => $branchId,
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => $profileId,
            'created_from_revision_id' => $profileId,
            'direct_write_policy' => 'allowed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profiles = Profile::with('branches')->where('id', $profileId)->get();

        $this->assertCount(1, $profiles);
        $branches = $profiles->first()->branches;

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $branches);
        $this->assertCount(1, $branches);
        $this->assertInstanceOf(ProfileBranch::class, $branches->first());
    }

    /**
     * Verify that direct model mutations outside an active ProjectorContext
     * trigger a ProjectionWriteForbiddenException.
     */
    public function test_it_prevents_direct_eloquent_writes_outside_projector_context(): void
    {
        $this->expectException(ProjectionWriteForbiddenException::class);

        $profile = new Profile([
            'id' => '00000000-0000-0000-0000-000000000010',
            'key' => 'unsafe-profile',
            'name' => 'Unsafe Direct Edit',
            'status' => 'active',
        ]);

        $profile->save();
    }

    /**
     * Verify that model mutations within an active ProjectorContext succeed.
     */
    public function test_it_allows_eloquent_writes_inside_projector_context(): void
    {
        $profile = app(ProjectorContext::class)->applying(function () {
            $profile = new Profile([
                'key' => 'safe-profile',
                'name' => 'Safe Projector Write',
                'status' => 'active',
                'main_branch_locked' => false,
            ]);

            $profile->save();

            return $profile;
        });

        $this->assertInstanceOf(Profile::class, $profile);
        $this->assertDatabaseHas('photon_profiles', [
            'id' => $profile->id,
            'name' => 'Safe Projector Write',
        ]);
    }
}
