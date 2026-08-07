<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\Pages\Views\ProfileViewFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\ProjectorContext;
use Mockery;
use Tests\TestCase;

class ProfileAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Mock Photon services to simulate ownership-based authorization.
     * 
     * NOTE: This mocks the behavior because the actual implementation in AppPhotonAuthorizer
     * is currently admin-only. These tests verify the HTTP boundary's compliance with the
     * PhotonAuthorizer/PhotonMutationAccess contracts.
     */
    protected function mockPhotonServicesForOwner(User $owner, string $profileId): void
    {
        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->andReturnUsing(
            function ($request, $documentKey) use ($owner, $profileId) {
                if (! $request->user()) {
                    return false;
                }
                
                // Collection-level access
                if ($documentKey === 'profiles') {
                    return $request->user()->hasRole('admin');
                }

                // Profile-scoped access
                return (string) $request->user()->id === (string) $owner->id && $documentKey === 'profile:' . $profileId;
            }
        );
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $mutationAccess = Mockery::mock(PhotonMutationAccess::class);
        $mutationAccess->shouldReceive('authorize')->andReturnUsing(
            function ($documentKey) use ($owner, $profileId) {
                $user = request()->user();
                if (! $user) {
                    throw new \Illuminate\Auth\AuthenticationException();
                }
                
                if ($documentKey === 'profiles' && $user->hasRole('admin')) {
                    return (string) $user->id;
                }

                if ((string) $user->id !== (string) $owner->id || $documentKey !== 'profile:' . $profileId) {
                    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Unauthorized');
                }
                return (string) $user->id;
            }
        );
        $this->app->instance(PhotonMutationAccess::class, $mutationAccess);
    }

    protected function createProfile(string $profileId): void
    {
        // Use factory for the read-model
        $profileView = app(ProjectorContext::class)->applying(fn() => ProfileViewFactory::new()->create([
            'id' => $profileId,
            'active_branch' => 'main',
            'latest_branch_name' => 'main',
        ]));
        $revisionId = $profileView->latest_revision_id;

        // Synchronize domain tables required by WebsiteProfileManager
        DB::table('photon_profiles')->insert([
            'id' => $profileId,
            'key' => $profileView->key,
            'name' => $profileView->name,
            'status' => $profileView->status,
            'active_branch' => $profileView->active_branch,
            'main_branch_locked' => $profileView->main_branch_locked,
            'source' => json_encode($profileView->source),
            'meta' => json_encode($profileView->meta),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('photon_profile_branches')->insert([
            'id' => (string) Str::uuid7(),
            'profile_id' => $profileId,
            'name' => 'main',
            'head_revision_id' => $revisionId,
            'is_main' => true,
            'is_locked' => false,
            'direct_write_policy' => 'allowed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('photon_profile_revisions')->insert([
            'id' => $revisionId,
            'profile_id' => $profileId,
            'branch_name' => 'main',
            'message' => 'Init',
            'tree_hash' => 'dummy',
            'tree' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('photon_profile_revision_views')->insert([
            'id' => $revisionId,
            'profile_id' => $profileId,
            'branch_name' => 'main',
            'message' => 'Init',
            'tree_hash' => 'dummy',
            'tree' => json_encode([]),
            'recorded_at' => $profileView->latest_recorded_at ?? now(),
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_workspace_allows_owner_to_view_profile_and_scopes_payload(): void
    {
        $owner = UserFactory::new()->create();
        $ownedProfileId = (string) Str::uuid7();
        $this->createProfile($ownedProfileId);
        
        $otherProfileId = (string) Str::uuid7();
        $this->createProfile($otherProfileId);

        $this->mockPhotonServicesForOwner($owner, $ownedProfileId);

        $response = $this->actingAs($owner)
            ->getJson("/api/photon-profiles/v1/workspace?profileId={$ownedProfileId}");

        $response->assertStatus(200);
        
        $json = $response->json();
        $this->assertArrayHasKey('activeWorkspace', $json);
        $this->assertEquals($ownedProfileId, $json['activeWorkspace']['profileId'] ?? null);
        
        // Profiles list should be scoped to authorized ones
        $this->assertArrayHasKey('profiles', $json);
        $profileIds = array_column($json['profiles'], 'id');
        $this->assertContains($ownedProfileId, $profileIds);
        $this->assertNotContains($otherProfileId, $profileIds);
    }

    public function test_workspace_denies_non_owner_from_viewing_profile(): void
    {
        $owner = UserFactory::new()->create();
        $nonOwner = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        $this->mockPhotonServicesForOwner($owner, $profileId);

        $response = $this->actingAs($nonOwner)
            ->getJson("/api/photon-profiles/v1/workspace?profileId={$profileId}");

        $response->assertStatus(403);
    }

    public function test_workspace_denies_access_to_ownerless_profile(): void
    {
        $user = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        
        // Mock authorizer to deny access (no owner)
        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->andReturn(false);
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $response = $this->actingAs($user)
            ->getJson("/api/photon-profiles/v1/workspace?profileId={$profileId}");

        $response->assertStatus(403);
    }

    public function test_workspace_denies_unauthenticated_user(): void
    {
        $owner = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        $this->mockPhotonServicesForOwner($owner, $profileId);

        $response = $this->getJson("/api/photon-profiles/v1/workspace?profileId={$profileId}");

        $response->assertStatus(401);
    }

    public function test_workspace_returns_403_for_missing_profile_id_because_collection_access_is_admin_only(): void
    {
        $owner = UserFactory::new()->create();

        $response = $this->actingAs($owner)
            ->getJson("/api/photon-profiles/v1/workspace");

        $response->assertStatus(403);
    }

    public function test_workspace_returns_404_for_non_existent_profile_if_authorized(): void
    {
        $owner = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        
        // Mock authorizer to allow access
        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->andReturn(true);
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $response = $this->actingAs($owner)
            ->getJson("/api/photon-profiles/v1/workspace?profileId={$profileId}");

        $response->assertStatus(404);
    }

    public function test_collection_endpoint_allows_admin_access(): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');

        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->with(Mockery::any(), 'profiles')->andReturn(true);
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $response = $this->actingAs($admin)
            ->getJson("/api/photon-profiles/v1/profiles");

        $this->assertNotEquals(403, $response->status());
    }

    public function test_collection_endpoint_denies_regular_user_access(): void
    {
        $user = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        
        $this->mockPhotonServicesForOwner($user, $profileId);

        $response = $this->actingAs($user)
            ->postJson("/api/photon-profiles/v1/profiles", [
                'name' => 'New Profile',
                'source' => ['type' => 'blank'],
            ]);

        $response->assertStatus(403);
    }

    public function test_collection_endpoint_returns_422_for_invalid_payload(): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
        $admin = UserFactory::new()->create();
        $admin->assignRole('admin');

        $authorizer = Mockery::mock(PhotonAuthorizer::class);
        $authorizer->shouldReceive('canManage')->with(Mockery::any(), 'profiles')->andReturn(true);
        $this->app->instance(PhotonAuthorizer::class, $authorizer);

        $response = $this->actingAs($admin)
            ->postJson("/api/photon-profiles/v1/profiles", [
                'name' => '', // Invalid
            ]);

        $response->assertStatus(422);
    }

    public function test_mutation_endpoints_allow_owner_access(): void
    {
        $owner = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        $this->mockPhotonServicesForOwner($owner, $profileId);
        
        $revisionId = DB::table('photon_profile_revisions')->where('profile_id', $profileId)->value('id');

        $endpoints = [
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/activate", 'payload' => []],
            ['method' => 'putJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/main-lock", 'payload' => ['locked' => true]],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/branches", 'payload' => ['name' => 'draft', 'fromRevisionId' => $revisionId]],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/merge-preview", 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/merge", 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/releases/" . Str::uuid7() . "/profile-revision", 'payload' => ['profileId' => $profileId, 'revisionId' => $revisionId]],
        ];

        foreach ($endpoints as $endpoint) {
            $method = $endpoint['method'];
            $response = $this->actingAs($owner)->$method($endpoint['uri'], $endpoint['payload']);
            
            // We expect non-403. It might be 200, 201, 404 (if logic not fully implemented), but NOT 403.
            $this->assertNotEquals(403, $response->status(), "Endpoint {$endpoint['uri']} should not be forbidden for owner.");
        }
    }

    public function test_mutation_endpoints_deny_non_owner_access(): void
    {
        $owner = UserFactory::new()->create();
        $nonOwner = UserFactory::new()->create();
        $profileId = (string) Str::uuid7();
        $this->createProfile($profileId);
        $this->mockPhotonServicesForOwner($owner, $profileId);

        $revisionId = DB::table('photon_profile_revisions')->where('profile_id', $profileId)->value('id');

        $endpoints = [
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/activate", 'payload' => []],
            ['method' => 'putJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/main-lock", 'payload' => ['locked' => true]],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/branches", 'payload' => ['name' => 'draft', 'fromRevisionId' => $revisionId]],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/merge-preview", 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/profiles/{$profileId}/merge", 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
            ['method' => 'postJson', 'uri' => "/api/photon-profiles/v1/releases/" . Str::uuid7() . "/profile-revision", 'payload' => ['profileId' => $profileId, 'revisionId' => $revisionId]],
        ];

        foreach ($endpoints as $endpoint) {
            $method = $endpoint['method'];
            $response = $this->actingAs($nonOwner)->$method($endpoint['uri'], $endpoint['payload']);
            $response->assertStatus(403, "Endpoint {$endpoint['uri']} should be forbidden for non-owner.");
        }
    }
}
