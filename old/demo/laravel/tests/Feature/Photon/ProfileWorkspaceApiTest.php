<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Profile\Views\ProfileView;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Sanctum::actingAs(makeProfileWorkspaceApiAdminUser());
});

it('creates a profile through the api and resolves its workspace dashboard', function (): void {
    $created = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Init Landing Profile',
        'activate' => true,
        'source' => [
            'type' => 'preset',
            'sourceId' => 'init-landing',
        ],
        'tree' => [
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
                                        'id' => 'hero',
                                        'module' => 'marketing-demo',
                                        'type' => 'hero-spotlight',
                                        'props' => [
                                            'title' => 'Profile landing',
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
                            'title' => 'Profile landing',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                ],
            ],
            'site' => [
                'regions' => [],
                'settings' => [
                    'design' => [
                        'presetId' => 'init-landing',
                    ],
                ],
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('profile.name', 'Init Landing Profile')
        ->assertJsonPath('profile.source.type', 'preset')
        ->assertJsonPath('workspace.profile.name', 'Init Landing Profile')
        ->assertJsonPath('workspace.capabilities.canEdit', true);

    $profileId = (string) $created->json('profile.id');

    $this->getJson('/api/photon-profiles/v1/workspace?profileId='.urlencode($profileId).'&branch=main')
        ->assertOk()
        ->assertJsonPath('profile.id', $profileId)
        ->assertJsonPath('branch.name', 'main')
        ->assertJsonPath('capabilities.canCommit', true)
        ->assertJsonPath('history.0.message', 'Initial profile revision');
});

it('exposes photon page resolution for a selected profile workspace', function (): void {
    $profile = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Workspace Preview',
        'activate' => true,
        'source' => [
            'type' => 'blank',
        ],
        'tree' => [
            'pages' => [
                'page:home' => [
                    'document' => [
                        'locales' => [
                            'en' => [
                                'id' => 'home',
                                'name' => 'Preview home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Preview home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Preview home',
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
        ],
    ])->assertCreated();

    $profileId = (string) $profile->json('profile.id');

    $resolved = $this->getJson(sprintf(
        '/api/photon/v1/pages/resolve?path=/&workspace[profileId]=%s&workspace[branch]=main',
        urlencode($profileId),
    ))
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $profileId)
        ->assertJsonPath('page.route', '/')
        ->assertJsonPath('document.name', 'Preview home')
        ->assertJsonPath('capabilities.canEdit', true)
        ->json();

    expect($resolved['workspace']['revisionId'] ?? null)->toBeNull()
        ->and($resolved['workspace']['headRevisionId'] ?? null)->toBeString()->not->toBe('');

    expect(ProfileView::query()->whereKey($profileId)->exists())->toBeTrue();
});

function makeProfileWorkspaceApiAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function makeProfileWorkspaceApiPlainUser(): User
{
    /** @var User $user */
    return UserFactory::new()->create();
}

/**
 * @param  list<string>  $allowedDocumentKeys
 */
function bindProfileWorkspaceApiAuthorizer(array $allowedDocumentKeys): void
{
    app()->forgetInstance(PhotonAuthorizer::class);
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowedDocumentKeys) implements PhotonAuthorizer
    {
        /**
         * @param  list<string>  $allowedDocumentKeys
         */
        public function __construct(
            private readonly array $allowedDocumentKeys,
        ) {
        }

        public function canManage(Request $request, string $documentKey): bool
        {
            return in_array($documentKey, $this->allowedDocumentKeys, true);
        }
    });
}
