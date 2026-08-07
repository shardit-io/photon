<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Mockery;
use Tests\TestCase;

/**
 * Edge-case and failure path tests for ProfileBranch RESTful API endpoints.
 */
class ProfileBranchApiEdgeTest extends TestCase
{
    use RefreshDatabase;

    private string $profileId;

    private string $branchId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->profileId = (string) Str::uuid7();
        $this->branchId = (string) Str::uuid7();

        // Seed profiles
        DB::table('photon_profiles')->insert([
            'id' => $this->profileId,
            'key' => 'edge-profile',
            'name' => 'Edge Profile',
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'source' => json_encode(['type' => 'blank']),
            'meta' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed branches
        DB::table('photon_profile_branches')->insert([
            'id' => $this->branchId,
            'profile_id' => $this->profileId,
            'name' => 'main',
            'head_revision_id' => (string) Str::uuid7(),
            'created_from_revision_id' => null,
            'is_main' => true,
            'is_locked' => false,
            'direct_write_policy' => 'allowed',
            'created_at' => now(),
            'updated_at' => now(),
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

    /**
     * Test behavior when profile_id query parameter is an array.
     * The controller validates profile_id, resulting in a 422 Unprocessable Entity.
     */
    public function test_index_with_array_profile_id_triggers_type_error_or_validation_failure(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileId]);

        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id[]='.$this->profileId);

        // Assert that a 422 validation failure is returned instead of an unhandled TypeError (500)
        $response->assertStatus(422);
    }

    /**
     * Test SQL injection probe in profile_id parameter.
     */
    public function test_index_with_sql_injection_attempt_in_profile_id(): void
    {
        $user = UserFactory::new()->create();
        $this->mockPhotonAuthorizer($user, [$this->profileId]);

        $injection = "{$this->profileId}' OR '1'='1";
        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id='.urlencode($injection));

        // It should return 403 Forbidden because the authorizer checks 'profile:' . $injection
        // which will fail authorization, thus failing safe.
        $response->assertStatus(403);
    }

    /**
     * Test extreme/invalid per_page values.
     */
    public function test_index_with_extreme_per_page_values(): void
    {
        $user = UserFactory::new()->create();
        // Since we are checking collection listing without profile_id filter, we need an admin user or mock permission
        $this->mockPhotonAuthorizer($user, [], true);

        // Test very large per_page
        $responseLarge = $this->actingAs($user)->getJson('/api/profile-branches?per_page=999999');
        $responseLarge->assertStatus(200);
        $this->assertLessThanOrEqual(100, $responseLarge->json('meta.per_page'));

        // Test negative per_page
        $responseNegative = $this->actingAs($user)->getJson('/api/profile-branches?per_page=-10');
        $responseNegative->assertStatus(200);
        $this->assertEquals(1, $responseNegative->json('meta.per_page'));

        // Test invalid type per_page
        $responseInvalid = $this->actingAs($user)->getJson('/api/profile-branches?per_page[]=5');
        $responseInvalid->assertStatus(200);
        $this->assertEquals(1, $responseInvalid->json('meta.per_page'));
    }

    /**
     * Test behavior when Authorizer throws an exception (fail closed validation).
     */
    public function test_fails_closed_when_authorizer_throws_exception(): void
    {
        $user = UserFactory::new()->create();

        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->andThrow(new \RuntimeException('Service unavailable'));
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $response = $this->actingAs($user)->getJson('/api/profile-branches?profile_id='.$this->profileId);

        // It must NOT expose data. It should fail with a 500 error or similar.
        $response->assertStatus(500);
    }
}
