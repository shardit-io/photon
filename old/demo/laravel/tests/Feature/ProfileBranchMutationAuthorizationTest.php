<?php

namespace Tests\Feature;

use App\Models\User;
use App\Photon\AppPhotonAuthorizer;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Init\Photon\Authorization\RequestPhotonMutationAccess;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Tests\TestCase;

class ProfileBranchMutationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_creation_rejects_non_owner_before_request_validation(): void
    {
        $owner = UserFactory::new()->create();
        $nonOwner = UserFactory::new()->create();
        ['profileId' => $profileId] = $this->createOwnedProfile($owner);

        $response = $this->actingAs($nonOwner)->postJson(
            "/api/photon-profiles/v1/profiles/{$profileId}/branches",
            [
                'name' => '',
                'fromRevisionId' => 'not-a-uuid',
            ],
        );

        $response->assertForbidden();
        $this->assertDatabaseMissing('photon_profile_branches', [
            'profile_id' => $profileId,
            'name' => '',
        ]);
    }

    public function test_branch_creation_uses_real_authorizer_bindings_and_projection_only_branch_hydration(): void
    {
        $owner = UserFactory::new()->create();
        ['profileId' => $profileId, 'revisionId' => $revisionId] = $this->createOwnedProfile($owner);

        $this->assertInstanceOf(AppPhotonAuthorizer::class, $this->app->make(PhotonAuthorizer::class));
        $this->assertInstanceOf(RequestPhotonMutationAccess::class, $this->app->make(PhotonMutationAccess::class));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($owner)->postJson(
            "/api/photon-profiles/v1/profiles/{$profileId}/branches",
            [
                'name' => 'draft',
                'fromRevisionId' => $revisionId,
            ],
        );

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertCreated()
            ->assertJsonPath('branch.profileId', $profileId)
            ->assertJsonPath('branch.name', 'draft')
            ->assertJsonPath('workspace.branch.name', 'draft');

        $this->assertDatabaseHas('photon_profile_branches', [
            'profile_id' => $profileId,
            'name' => 'draft',
        ]);

        $createdBy = DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_by');

        $this->assertSame((string) $owner->getKey(), json_decode((string) $createdBy, true, flags: JSON_THROW_ON_ERROR)['id'] ?? null);
        $this->assertCount(1, $this->projectedBranchLookupQueries($queries, $profileId, 'draft'));
        $this->assertCount(1, $this->fullBranchHydrationQueries($queries));
        $this->assertCount(0, $this->importedBranchHydrationQueries($queries));
    }

    /**
     * @return array{profileId: string, revisionId: string}
     */
    protected function createOwnedProfile(User $owner): array
    {
        $result = $this->app->make(WebsiteProfileManager::class)->createProfile(
            name: 'Managed Profile',
            source: WebsiteProfileSource::fromArray(['type' => 'blank']),
            actor: [
                'id' => (string) $owner->getKey(),
                'type' => 'user',
                'label' => (string) $owner->name,
                'email' => (string) $owner->email,
            ],
        );

        return [
            'profileId' => (string) ($result['profile']['id'] ?? ''),
            'revisionId' => (string) ($result['revision']['id'] ?? ''),
        ];
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    protected function projectedBranchLookupQueries(array $queries, string $profileId, string $branchName): array
    {
        return array_values(array_filter($queries, static function (array $query) use ($profileId, $branchName): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_profile_branches"')
                && str_contains($sql, 'limit 1')
                && ! str_contains($sql, 'exists')
                && in_array($profileId, $query['bindings'], true)
                && in_array($branchName, $query['bindings'], true);
        }));
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    protected function fullBranchHydrationQueries(array $queries): array
    {
        return array_values(array_filter($queries, static function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_profile_branches"')
                && str_contains($sql, 'order by "is_main" desc')
                && str_contains($sql, '"name" asc');
        }));
    }

    /**
     * @param  list<array{query: string, bindings: array<int, mixed>, time?: float}>  $queries
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    protected function importedBranchHydrationQueries(array $queries): array
    {
        return array_values(array_filter($queries, static function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "photon_events"')
                && str_contains($sql, 'distinct on')
                && str_contains($sql, 'payload')
                && str_contains($sql, 'as branch_name');
        }));
    }
}
