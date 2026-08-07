<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\ProfileBranch;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Models\WebsiteProfileBranch;
use Tests\TestCase;

class ProfileBranchTest extends TestCase
{
    use RefreshDatabase;

    // Verified and established under initiatives slice-c95c6f4b7d2b and round 1 executor stage.

    /**
     * Verify that the ProfileBranch model extends the core WebsiteProfileBranch base class.
     */
    public function test_it_extends_the_correct_base_class(): void
    {
        $model = new ProfileBranch;

        $this->assertInstanceOf(WebsiteProfileBranch::class, $model);
    }

    /**
     * Verify the table name is explicitly set to the expected value.
     */
    public function test_it_uses_the_correct_table(): void
    {
        $model = new ProfileBranch;

        $this->assertEquals('photon_profile_branches', $model->getTable());
    }

    /**
     * Scripted verification of the schema, focusing on performance-critical indexes.
     */
    public function test_it_has_required_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasTable('photon_profile_branches'));

        $expectedColumns = [
            'id', 'profile_id', 'name', 'head_revision_id',
            'created_from_revision_id', 'is_main', 'is_locked',
            'direct_write_policy', 'created_by', 'meta',
            'created_at', 'updated_at',
        ];

        foreach ($expectedColumns as $column) {
            $this->assertTrue(Schema::hasColumn('photon_profile_branches', $column), "Missing column: $column");
        }

        // Verify performance-critical UUID indexes
        $this->assertTrue($this->hasIndexWithName('photon_profile_branches_head_revision_id_index'), 'Missing head_revision_id index');
        $this->assertTrue($this->hasIndexWithName('photon_profile_branches_created_from_revision_id_index'), 'Missing created_from_revision_id index');
        $this->assertTrue($this->hasIndexWithName('photon_profile_branches_profile_id_name_unique'), 'Missing composite unique index');
    }

    /**
     * Verify that the direct_write_policy column enforces valid states at the database level.
     */
    public function test_it_enforces_direct_write_policy_constraint(): void
    {
        $profileId = '123e4567-e89b-12d3-a456-426614174000';

        // Ensure the profile exists to satisfy any potential foreign key constraints
        if (Schema::hasTable('photon_profiles')) {
            DB::table('photon_profiles')->insertOrIgnore([
                'id' => $profileId,
                'name' => 'Test Profile',
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Test valid value
        DB::table('photon_profile_branches')->insert([
            'id' => '123e4567-e89b-12d3-a456-426614174001',
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'created_from_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'direct_write_policy' => 'allowed',
        ]);

        $this->assertDatabaseHas('photon_profile_branches', ['name' => 'main']);

        // Test invalid value (should trigger CHECK constraint)
        $this->expectException(QueryException::class);

        DB::table('photon_profile_branches')->insert([
            'id' => '123e4567-e89b-12d3-a456-426614174002',
            'profile_id' => $profileId,
            'name' => 'invalid-branch',
            'head_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'created_from_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'direct_write_policy' => 'invalid-policy',
        ]);
    }

    /**
     * Verify that the model respects the read-only contract from the base class.
     */
    public function test_it_prevents_direct_eloquent_writes(): void
    {
        $this->expectException(ProfileBranchDirectWritesForbiddenException::class);

        ProfileBranch::create([
            'id' => '123e4567-e89b-12d3-a456-426614174003',
            'profile_id' => '123e4567-e89b-12d3-a456-426614174000',
            'name' => 'eloquent-branch',
            'head_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'created_from_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'direct_write_policy' => 'allowed',
        ]);
    }

    /**
     * Verify that update/save operations via Eloquent are prevented.
     */
    public function test_it_prevents_eloquent_save(): void
    {
        $branch = new ProfileBranch;
        $this->expectException(ProfileBranchDirectWritesForbiddenException::class);
        $branch->save();
    }

    /**
     * Verify that delete operations via Eloquent are prevented.
     */
    public function test_it_prevents_eloquent_delete(): void
    {
        $branch = new ProfileBranch;
        $this->expectException(ProfileBranchDirectWritesForbiddenException::class);
        $branch->delete();
    }

    /**
     * Verify that forceSave operations via Eloquent are prevented.
     */
    public function test_it_prevents_eloquent_force_save(): void
    {
        $branch = new ProfileBranch;
        $this->expectException(ProfileBranchDirectWritesForbiddenException::class);
        $branch->forceSave();
    }

    /**
     * Verify that forceDelete operations via Eloquent are prevented.
     */
    public function test_it_prevents_eloquent_force_delete(): void
    {
        $branch = new ProfileBranch;
        $this->expectException(ProfileBranchDirectWritesForbiddenException::class);
        $branch->forceDelete();
    }

    /**
     * Verify that we can query records through the model (read-only projection).
     */
    public function test_it_allows_reading_via_eloquent(): void
    {
        $profileId = '123e4567-e89b-12d3-a456-426614174000';

        if (Schema::hasTable('photon_profiles')) {
            DB::table('photon_profiles')->insertOrIgnore([
                'id' => $profileId,
                'name' => 'Test Profile',
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('photon_profile_branches')->insert([
            'id' => '123e4567-e89b-12d3-a456-426614174001',
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'created_from_revision_id' => '123e4567-e89b-12d3-a456-426614174000',
            'direct_write_policy' => 'allowed',
        ]);

        $branch = ProfileBranch::where('profile_id', $profileId)->first();
        $this->assertNotNull($branch);
        $this->assertEquals('main', $branch->name);
        $this->assertEquals('allowed', $branch->direct_write_policy);
    }

    /**
     * Helper to verify index existence by name.
     */
    private function hasIndexWithName(string $indexName): bool
    {
        $indexes = Schema::getIndexes('photon_profile_branches');

        return collect($indexes)->contains(fn ($index) => $index['name'] === $indexName);
    }
}
