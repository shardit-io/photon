<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Profiles;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Tests\TestCase;

final class WebsiteProfileManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_bound_manager_creates_a_same_profile_branch_without_rewriting_main_branch_owner(): void
    {
        $ownerActor = $this->actor('owner-1', 'Main Owner');
        $branchActor = $this->actor('owner-2', 'Branch Owner');
        $created = $this->createProfile('Source Profile', $ownerActor);
        $profileId = (string) $created['profile']['id'];
        $mainRevisionId = (string) $created['revision']['id'];

        $branch = $this->manager()->createBranch($profileId, 'draft', $mainRevisionId, $branchActor);

        $this->assertSame($profileId, $branch['profileId']);
        $this->assertSame('draft', $branch['name']);
        $this->assertSame($mainRevisionId, $branch['headRevisionId']);
        $this->assertSame($mainRevisionId, $branch['createdFromRevisionId']);
        $this->assertSame(1, DB::table('photon_profile_views')->count());
        $this->assertSame(2, DB::table('photon_profile_branches')->where('profile_id', $profileId)->count());

        $mainCreatedBy = DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'main')
            ->value('created_by');
        $draftCreatedBy = DB::table('photon_profile_branches')
            ->where('profile_id', $profileId)
            ->where('name', 'draft')
            ->value('created_by');

        $this->assertSame($ownerActor, json_decode((string) $mainCreatedBy, true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame($branchActor, json_decode((string) $draftCreatedBy, true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_container_bound_manager_rejects_missing_source_revisions_without_creating_a_visible_branch(): void
    {
        $actor = $this->actor('owner-3', 'Smoke Owner');
        $created = $this->createProfile('Source A', $actor);
        $profileId = (string) $created['profile']['id'];
        $missingRevisionId = (string) Str::uuid7();
        $profileCountBefore = DB::table('photon_profile_views')->count();
        $eventCountBefore = DB::table('photon_events')->count();

        try {
            $this->manager()->createBranch($profileId, 'missing-source', $missingRevisionId, $actor);
            $this->fail('Expected the source revision to be rejected.');
        } catch (ProfileWorkspaceNotFoundException $exception) {
            $this->assertSame('Website profile revision not found.', $exception->getMessage());
        }

        $this->assertSame($profileCountBefore, DB::table('photon_profile_views')->count());
        $this->assertSame($eventCountBefore, DB::table('photon_events')->count());
        $this->assertFalse(
            DB::table('photon_profile_branches')
                ->where('profile_id', $profileId)
                ->where('name', 'missing-source')
                ->exists(),
        );
    }

    /**
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    private function createProfile(string $name, array $actor): array
    {
        return $this->manager()->createProfile(
            name: $name,
            source: WebsiteProfileSource::fromArray(['type' => 'blank']),
            actor: $actor,
            tree: [
                'site' => [
                    'regions' => [],
                    'settings' => [
                        'title' => $name,
                    ],
                ],
            ],
        );
    }

    private function manager(): WebsiteProfileManager
    {
        return $this->app->make(WebsiteProfileManager::class);
    }

    /**
     * @return array<string, string>
     */
    private function actor(string $id, string $label): array
    {
        return [
            'id' => $id,
            'type' => 'user',
            'label' => $label,
        ];
    }
}
