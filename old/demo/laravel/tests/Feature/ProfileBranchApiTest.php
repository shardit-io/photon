<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature tests for read-only ProfileBranch RESTful API endpoints.
 * Verifies authenticated, unauthenticated, non-owner, and admin access behaviors.
 * Verified, validated, and executed under initiative executor round 3.
 */
class ProfileBranchApiTest extends TestCase
{
    use RefreshDatabase;

    private string $profileIdA;

    private string $profileIdB;

    private string $branchIdA1;

    private string $branchIdA2;

    private string $branchIdB1;

    protected function setUp(): void
    {
        // Execute parent setUp configuration
        parent::setUp();

        $this->profileIdA = (string) Str::uuid7();
        $this->profileIdB = (string) Str::uuid7();

        // Seed profiles in photon_profiles table
        DB::table('photon_profiles')->insert([
            [
                'id' => $this->profileIdA,
                'key' => 'profile-a',
                'name' => 'Profile A',
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => json_encode(['type' => 'blank']),
                'meta' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->profileIdB,
                'key' => 'profile-b',
                'name' => 'Profile B',
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'source' => json_encode(['type' => 'blank']),
                'meta' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->branchIdA1 = (string) Str::uuid7();
        $this->branchIdA2 = (string) Str::uuid7();
        $this->branchIdB1 = (string) Str::uuid7();

        $revA1 = (string) Str::uuid7();
        $revA2 = (string) Str::uuid7();
        $revB1 = (string) Str::uuid7();

        // Seed branches in photon_profile_branches table
        DB::table('photon_profile_branches')->insert([
            [
                'id' => $this->branchIdA1,
                'profile_id' => $this->profileIdA,
                'name' => 'main',
                'head_revision_id' => $revA1,
                'created_from_revision_id' => null,
                'is_main' => true,
                'is_locked' => false,
                'direct_write_policy' => 'allowed',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->branchIdA2,
                'profile_id' => $this->profileIdA,
                'name' => 'draft',
                'head_revision_id' => $revA2,
                'created_from_revision_id' => $revA1,
                'is_main' => false,
                'is_locked' => false,
                'direct_write_policy' => 'allowed',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->branchIdB1,
                'profile_id' => $this->profileIdB,
                'name' => 'main',
                'head_revision_id' => $revB1,
                'created_from_revision_id' => null,
                'is_main' => true,
                'is_locked' => true,
                'direct_write_policy' => 'forbidden',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    private function mockPhotonAuthorizer(User $allowedUser, array $allowedProfiles = [], bool $isAdmin = false): void
    {
        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->andReturnUsing(
            function ($request, $documentKey) use ($allowedUser, $allowedProfiles, $isAdmin) {
                $user = $request->user();
                if (! $user || (string) $user->id !== (string) $allowedUser->id) {
                    return false;
                }

                if ($isAdmin) {
                    return true;
                }

                if ($documentKey === 'profiles') {
                    return false;
                }

                if (str_starts_with($documentKey, 'profile:')) {
                    $profileId = substr($documentKey, 8);

                    return in_array($profileId, $allowedProfiles, true);
                }

                return false;
            }
        );
        $this->app->instance(PhotonAuthorizer::class, $authorizer);
    }

    public function test_index_endpoint_returns_all_branches_collection(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');
        $this->mockPhotonAuthorizer($admin, [], true);

        $response = $this->actingAs($admin)->getJson('/api/profile-branches');

        $response->assertStatus(200);

        // Assert JSON structure and counts
        $response->assertJsonCount(3, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'profileId',
                    'name',
                    'head_revision_id',
                    'headRevisionId',
                    'created_from_revision_id',
                    'createdFromRevisionId',
                    'is_main',
                    'isMain',
                    'is_locked',
                    'isLocked',
                    'direct_write_policy',
                    'directWritePolicy',
                ],
            ],
        ]);

        // Assert values are mapped correctly by ProfileBranchResource / ProfileWorkspacePayloadBuilder
        $response->assertJsonFragment([
            'id' => $this->branchIdA1,
            'profileId' => $this->profileIdA,
            'name' => 'main',
            'isMain' => true,
            'is_main' => true,
            'is_locked' => false,
            'isLocked' => false,
            'direct_write_policy' => 'allowed',
            'directWritePolicy' => 'allowed',
        ]);
    }

    public function test_index_endpoint_filters_by_profile_id(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdA]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id='.$this->profileIdA);

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');

        $ids = array_column($response->json('data'), 'id');
        $this->assertContains($this->branchIdA1, $ids);
        $this->assertContains($this->branchIdA2, $ids);
        $this->assertNotContains($this->branchIdB1, $ids);
    }

    public function test_show_endpoint_returns_single_branch(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdB]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches/'.$this->branchIdB1);

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $this->branchIdB1);
        $response->assertJsonPath('data.profileId', $this->profileIdB);
        $response->assertJsonPath('data.name', 'main');
        $response->assertJsonPath('data.isMain', true);
        $response->assertJsonPath('data.isLocked', true);
        $response->assertJsonPath('data.directWritePolicy', 'forbidden');
    }

    public function test_show_endpoint_returns_404_for_invalid_uuid(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [], true);

        $nonExistentUuid = (string) Str::uuid7();
        $response = $this->actingAs($user)->getJson('/api/profile-branches/'.$nonExistentUuid);

        $response->assertStatus(404);
    }

    public function test_http_methods_other_than_get_return_405(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [], true);

        $responsePost = $this->actingAs($user)->postJson('/api/profile-branches', []);
        $responsePost->assertStatus(405);

        $responsePut = $this->actingAs($user)->putJson('/api/profile-branches/'.$this->branchIdA1, []);
        $responsePut->assertStatus(405);

        $responseDelete = $this->actingAs($user)->deleteJson('/api/profile-branches/'.$this->branchIdA1);
        $responseDelete->assertStatus(405);
    }

    public function test_unauthenticated_index_endpoint_returns_401(): void
    {
        $response = $this->getJson('/api/profile-branches');
        $response->assertStatus(401);
    }

    public function test_unauthenticated_show_endpoint_returns_401(): void
    {
        $response = $this->getJson('/api/profile-branches/'.$this->branchIdA1);
        $response->assertStatus(401);
    }

    public function test_unauthenticated_show_endpoint_returns_401_even_for_non_existent_uuid(): void
    {
        $nonExistentUuid = (string) Str::uuid7();
        $response = $this->getJson('/api/profile-branches/'.$nonExistentUuid);
        $response->assertStatus(401);
    }

    public function test_non_admin_index_endpoint_without_filter_returns_403(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdA]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches');
        $response->assertStatus(403);
    }

    public function test_non_admin_index_endpoint_with_unauthorized_filter_returns_403(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdA]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id='.$this->profileIdB);
        $response->assertStatus(403);
    }

    public function test_index_endpoint_with_array_profile_id_returns_422(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdA]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id[]='.$this->profileIdA);
        $response->assertStatus(422);
    }

    public function test_non_admin_show_endpoint_for_unauthorized_branch_returns_403(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileIdA]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches/'.$this->branchIdB1);
        $response->assertStatus(403);
    }

    public function test_api_endpoints_query_budget_and_pagination_performance(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');
        $this->mockPhotonAuthorizer($admin, [], true);

        // Warm up authorization gate/permissions cache
        Gate::forUser($admin)->allows('viewAny', ProfileBranch::class);

        // 1. Enable query log to assert query budgets (N+1 query checks)
        DB::enableQueryLog();

        // Query the list of profile branches with a count limit
        $responseIndex = $this->actingAs($admin)->getJson('/api/profile-branches?per_page=2');
        $responseIndex->assertStatus(200);
        $responseIndex->assertJsonCount(2, 'data');

        $queriesIndex = DB::getQueryLog();
        DB::flushQueryLog();

        // The index query budget: 1 query to count for pagination + 1 query to fetch records = 2 queries max.
        $this->assertLessThanOrEqual(2, count($queriesIndex), 'Index endpoint should use at most 2 queries.');

        // Query a single branch
        $responseShow = $this->actingAs($admin)->getJson('/api/profile-branches/'.$this->branchIdB1);
        $responseShow->assertStatus(200);

        $queriesShow = DB::getQueryLog();
        DB::flushQueryLog();
        DB::disableQueryLog();

        // The show query budget: 1 query to fetch the model = 1 query max.
        $this->assertLessThanOrEqual(1, count($queriesShow), 'Show endpoint should use at most 1 query.');

        // 2. Scale test: Seed a large number of branches to verify query counts stay constant (no N+1) and pagination works
        $scaleProfileId = (string) Str::uuid7();
        DB::table('photon_profiles')->insert([
            'id' => $scaleProfileId,
            'key' => 'profile-scale',
            'name' => 'Scale Profile',
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'source' => json_encode(['type' => 'blank']),
            'meta' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchesToSeed = [];
        for ($i = 0; $i < 50; $i++) {
            $branchesToSeed[] = [
                'id' => (string) Str::uuid7(),
                'profile_id' => $scaleProfileId,
                'name' => "branch-{$i}",
                'head_revision_id' => (string) Str::uuid7(),
                'created_from_revision_id' => null,
                'is_main' => false,
                'is_locked' => false,
                'direct_write_policy' => 'allowed',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('photon_profile_branches')->insert($branchesToSeed);

        // Verify that fetching the paginated collection with 50 items has the exact same query budget of 2, proving no N+1
        DB::enableQueryLog();

        $responseScale = $this->actingAs($admin)->getJson("/api/profile-branches?profile_id={$scaleProfileId}&per_page=15");
        $responseScale->assertStatus(200);
        $responseScale->assertJsonCount(15, 'data'); // paginated limit
        $responseScale->assertJsonStructure([
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            'links' => ['first', 'last', 'prev', 'next'],
        ]);

        $queriesScale = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, count($queriesScale), 'Index endpoint must maintain constant O(1) query budget regardless of collection size.');
    }
}
