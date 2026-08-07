<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

it('ignores explicit draft profile overrides for guest public page requests', function (): void {
    $profiles = app(WebsiteProfileManager::class);

    $active = $profiles->createProfile(
        'Public Active Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'system'],
        tree: publicWorkspaceSecurityTree('Public hero'),
        activate: true,
    );
    $draft = $profiles->createProfile(
        'Hidden Draft Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'system'],
        tree: publicWorkspaceSecurityTree('Private draft hero'),
        activate: false,
    );

    $activeProfileId = (string) $active['profile']['id'];
    $draftProfileId = (string) $draft['profile']['id'];

    $this->getJson(sprintf(
        '/api/photon/v1/pages/resolve?path=/&workspace[profileId]=%s&workspace[branch]=main',
        urlencode($draftProfileId),
    ))
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $activeProfileId)
        ->assertJsonPath('workspace.branch', 'main')
        ->assertJsonPath('document.blocks.0.props.title', 'Public hero');
});

it('allows manage-capable public page requests to resolve an explicit draft profile', function (): void {
    Sanctum::actingAs(makePublicWorkspaceSecurityAdminUser());

    $profiles = app(WebsiteProfileManager::class);

    $active = $profiles->createProfile(
        'Public Active Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'system'],
        tree: publicWorkspaceSecurityTree('Public hero'),
        activate: true,
    );
    $draft = $profiles->createProfile(
        'Preview Draft Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        actor: ['id' => 'system'],
        tree: publicWorkspaceSecurityTree('Private draft hero'),
        activate: false,
    );

    $activeProfileId = (string) $active['profile']['id'];
    $draftProfileId = (string) $draft['profile']['id'];

    $this->getJson(sprintf(
        '/api/photon/v1/pages/resolve?path=/&workspace[profileId]=%s&workspace[branch]=main',
        urlencode($draftProfileId),
    ))
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $draftProfileId)
        ->assertJsonPath('workspace.branch', 'main')
        ->assertJsonPath('document.blocks.0.props.title', 'Private draft hero');

    $this->getJson(sprintf(
        '/api/photon/v1/pages/resolve?path=/&workspace[profileId]=%s&workspace[branch]=main',
        urlencode($activeProfileId),
    ))
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $activeProfileId)
        ->assertJsonPath('document.blocks.0.props.title', 'Public hero');
});

function makePublicWorkspaceSecurityAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @return array<string, mixed>
 */
function publicWorkspaceSecurityTree(string $heroTitle): array
{
    return [
        'pages' => [
            'page:home' => [
                'document' => [
                    'locales' => [
                        'en' => [
                            'id' => 'home',
                            'name' => 'Home',
                            'route' => '/',
                            'updatedAt' => now()->toISOString(),
                            'blocks' => [
                                [
                                    'id' => 'hero-spotlight',
                                    'module' => 'marketing-demo',
                                    'type' => 'hero-spotlight',
                                    'props' => [
                                        'title' => $heroTitle,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'settings' => [
                    'page' => [
                        'name' => 'Home',
                        'path' => '/',
                    ],
                    'template' => [],
                    'record' => [],
                ],
                'resources' => [],
                'seo' => [
                    'page' => [
                        'title' => $heroTitle,
                    ],
                    'template' => [],
                    'record' => [],
                ],
            ],
        ],
        'site' => [
            'regions' => [],
            'settings' => [],
        ],
    ];
}
