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

it('does not expose unrelated profile metadata through a profile-scoped workspace response', function (): void {
    $allowed = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Allowed Workspace',
        'activate' => false,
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
                                'name' => 'Allowed home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Allowed home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Allowed home',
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

    $denied = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Denied Workspace',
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
                                'name' => 'Denied home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Denied home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Denied home',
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

    $allowedProfileId = (string) $allowed->json('profile.id');
    $deniedProfileId = (string) $denied->json('profile.id');

    bindProfileWorkspaceApiAuthorizer(['profile:'.$allowedProfileId]);

    $response = $this->getJson('/api/photon-profiles/v1/workspace?profileId='.urlencode($allowedProfileId).'&branch=main')
        ->assertOk()
        ->assertJsonPath('profile.id', $allowedProfileId)
        ->assertJsonCount(1, 'profiles')
        ->assertJsonPath('profiles.0.id', $allowedProfileId);

    expect(collect($response->json('profiles'))->pluck('id')->all())
        ->toBe([$allowedProfileId])
        ->and($response->json('activeWorkspace'))->toBeNull()
        ->and($response->json('profile.id'))->not->toBe($deniedProfileId);
});

it('keeps profile-scoped mutation responses constrained to the authorized profile collection', function (): void {
    $allowed = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Scoped Mutation Workspace',
        'activate' => false,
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
                                'name' => 'Scoped home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Scoped home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Scoped home',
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

    $denied = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Unscoped Active Workspace',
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
                                'name' => 'Denied home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Denied home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Denied home',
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

    $allowedProfileId = (string) $allowed->json('profile.id');
    $allowedMainRevisionId = (string) $allowed->json('revision.id');
    $deniedProfileId = (string) $denied->json('profile.id');

    bindProfileWorkspaceApiAuthorizer(['profile:'.$allowedProfileId]);

    $createdBranch = $this->postJson(sprintf('/api/photon-profiles/v1/profiles/%s/branches', urlencode($allowedProfileId)), [
        'name' => 'draft',
        'fromRevisionId' => $allowedMainRevisionId,
    ])->assertCreated()
        ->assertJsonPath('branch.name', 'draft')
        ->assertJsonPath('workspace.profile.id', $allowedProfileId)
        ->assertJsonCount(1, 'workspace.profiles')
        ->assertJsonPath('workspace.profiles.0.id', $allowedProfileId)
        ->assertJsonPath('workspace.activeWorkspace', null);

    expect(collect($createdBranch->json('workspace.profiles'))->pluck('id')->all())
        ->toBe([$allowedProfileId])
        ->and($createdBranch->json('workspace.profile.id'))->not->toBe($deniedProfileId);

    $activated = $this->postJson(sprintf('/api/photon-profiles/v1/profiles/%s/activate', urlencode($allowedProfileId)))
        ->assertOk()
        ->assertJsonPath('workspace.profile.id', $allowedProfileId)
        ->assertJsonCount(1, 'workspace.profiles')
        ->assertJsonPath('workspace.profiles.0.id', $allowedProfileId)
        ->assertJsonPath('workspace.activeWorkspace.profileId', $allowedProfileId);

    expect(collect($activated->json('workspace.profiles'))->pluck('id')->all())
        ->toBe([$allowedProfileId])
        ->and($activated->json('workspace.activeWorkspace.profileId'))->not->toBe($deniedProfileId);
});

it('forbids non-managers from reading profile workspaces', function (): void {
    $created = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Protected Workspace',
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
                                'name' => 'Workspace home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Workspace home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Workspace home',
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

    Sanctum::actingAs(makeProfileWorkspaceApiPlainUser());

    $this->getJson('/api/photon-profiles/v1/workspace?profileId='.urlencode((string) $created->json('profile.id')).'&branch=main')
        ->assertForbidden();
});

it('forbids non-managers from profile creation and mutation endpoints', function (): void {
    Sanctum::actingAs(makeProfileWorkspaceApiPlainUser());

    $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Forbidden Profile',
        'source' => [
            'type' => 'blank',
        ],
    ])->assertForbidden();

    Sanctum::actingAs(makeProfileWorkspaceApiAdminUser());

    $created = $this->postJson('/api/photon-profiles/v1/profiles', [
        'name' => 'Protected Mutation Profile',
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
                                'name' => 'Protected home',
                                'route' => '/',
                                'updatedAt' => now()->toISOString(),
                                'blocks' => [],
                            ],
                        ],
                    ],
                    'settings' => [
                        'page' => [
                            'name' => 'Protected home',
                            'path' => '/',
                        ],
                        'template' => [],
                        'record' => [],
                    ],
                    'resources' => [],
                    'seo' => [
                        'page' => [
                            'title' => 'Protected home',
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

    $profileId = (string) $created->json('profile.id');
    $mainRevisionId = (string) $created->json('revision.id');

    $this->postJson(sprintf('/api/photon-profiles/v1/profiles/%s/branches', urlencode($profileId)), [
        'name' => 'draft',
        'fromRevisionId' => $mainRevisionId,
    ])->assertCreated();

    Sanctum::actingAs(makeProfileWorkspaceApiPlainUser());

    $routeMatrix = [
        ['method' => 'postJson', 'uri' => sprintf('/api/photon-profiles/v1/profiles/%s/activate', urlencode($profileId)), 'payload' => []],
        ['method' => 'putJson', 'uri' => sprintf('/api/photon-profiles/v1/profiles/%s/main-lock', urlencode($profileId)), 'payload' => ['locked' => true]],
        ['method' => 'postJson', 'uri' => sprintf('/api/photon-profiles/v1/profiles/%s/branches', urlencode($profileId)), 'payload' => ['name' => 'blocked-branch', 'fromRevisionId' => $mainRevisionId]],
        ['method' => 'postJson', 'uri' => sprintf('/api/photon-profiles/v1/profiles/%s/merge-preview', urlencode($profileId)), 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
        ['method' => 'postJson', 'uri' => sprintf('/api/photon-profiles/v1/profiles/%s/merge', urlencode($profileId)), 'payload' => ['sourceBranch' => 'draft', 'targetBranch' => 'main', 'strategy' => 'manual']],
        ['method' => 'postJson', 'uri' => '/api/photon-profiles/v1/releases/11111111-1111-1111-1111-111111111111/profile-revision', 'payload' => ['profileId' => $profileId, 'revisionId' => $mainRevisionId]],
    ];

    foreach ($routeMatrix as $case) {
        $response = $case['method'] === 'putJson'
            ? $this->putJson($case['uri'], $case['payload'])
            : $this->postJson($case['uri'], $case['payload']);

        $response->assertForbidden();
    }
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
