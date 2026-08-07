<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Str;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\VersionedState\ProjectorContext;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config()->set('media-library.disk_name', 'public');
    config()->set('photon.asset_disk', 'public');
});

it('isolates static pages and site settings per workspace while exposing workspace metadata', function () {
    Sanctum::actingAs(makeWorkspaceAwareAdminUser());

    $workspace = createWorkspaceAwareProfile();

    $created = $this->postJson('/api/photon/v1/pages', [
        'workspace' => $workspace,
        'expectedHeadRevisionId' => $workspace['headRevisionId'],
        'name' => 'Workspace Landing',
        'route' => 'workspace-landing',
        'site' => [
            'settings' => [
                'design' => [
                    'backgroundColor' => '#112233',
                ],
            ],
        ],
    ]);

    $created
        ->assertCreated()
        ->assertJsonPath('workspace.profileId', $workspace['profileId'])
        ->assertJsonPath('workspace.branch', 'draft')
        ->assertJsonPath('workspace.readonly', false)
        ->assertJsonPath('capabilities.canEdit', true)
        ->assertJsonPath('document.route', '/workspace-landing')
        ->assertJsonPath('site.settings.design.backgroundColor', '#112233');

    $this->getJson('/api/photon/v1/pages')
        ->assertOk()
        ->assertJsonPath('workspace.isDefault', true);

    $this->getJson('/api/photon/v1/pages/resolve?path=/workspace-landing')
        ->assertNotFound();

    $this->getJson('/api/photon/v1/pages/resolve?path=/workspace-landing&workspace[profileId]=' . urlencode($workspace['profileId']) . '&workspace[branch]=draft')
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $workspace['profileId'])
        ->assertJsonPath('workspace.branch', 'draft')
        ->assertJsonPath('page.route', '/workspace-landing')
        ->assertJsonPath('site.settings.design.backgroundColor', '#112233');

    $workspacePages = collect(
        $this->getJson('/api/photon/v1/pages?workspace[profileId]=' . urlencode($workspace['profileId']) . '&workspace[branch]=draft')
            ->assertOk()
            ->json('pages')
    );

    expect($workspacePages->pluck('key')->all())->toContain('page:workspace-landing');
});

it('returns a conflict instead of a server error for stale workspace page saves', function () {
    Sanctum::actingAs(makeWorkspaceAwareAdminUser());

    $workspace = createWorkspaceAwareProfile();

    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path=/&workspace[profileId]=' . urlencode($workspace['profileId']) . '&workspace[branch]=draft')
        ->assertOk()
        ->json();

    $this->putJson('/api/photon/v1/pages/' . rawurlencode($resolved['page']['key']), [
        'workspace' => $workspace,
        'expectedHeadRevisionId' => 'stale-revision',
        'path' => '/',
        'document' => $resolved['document'],
        'resources' => $resolved['resources'] ?? [],
        'pageSettings' => $resolved['pageSettings'] ?? [],
        'site' => $resolved['site'] ?? [],
    ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'photon_workspace_head_mismatch')
        ->assertJsonPath('expectedHeadRevisionId', 'stale-revision')
        ->assertJsonPath('currentHeadRevisionId', $resolved['workspace']['headRevisionId']);
});

it('keeps publication record edits and seo overrides isolated inside a workspace branch', function () {
    Sanctum::actingAs(makeWorkspaceAwareAdminUser());

    $publication = createWorkspaceAwarePublication([
        'title' => 'Original news entry',
        'slug' => 'workspace-news-entry',
        'excerpt' => 'Original excerpt',
        'content' => workspaceAwareRichTextDocument('Original body'),
    ]);

    $workspace = createWorkspaceAwareProfile();

    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path=/news/workspace-news-entry&workspace[profileId]=' . urlencode($workspace['profileId']) . '&workspace[branch]=draft')
        ->assertOk()
        ->assertJsonPath('workspace.profileId', $workspace['profileId'])
        ->json();

    $save = $this->putJson('/api/photon/v1/pages/'.rawurlencode('publication:news:single'), [
        'workspace' => $workspace,
        'expectedHeadRevisionId' => $resolved['workspace']['headRevisionId'],
        'path' => '/news/workspace-news-entry',
        'document' => $resolved['document'],
        'resources' => [
            'publication' => [
                'title' => 'Workspace draft title',
                'excerpt' => 'Workspace draft excerpt',
                'content' => workspaceAwareRichTextDocument('Workspace body'),
            ],
        ],
        'pageSettings' => [
            'record' => [
                'path' => '/news/workspace-news-entry',
                'seo' => [
                    'id' => null,
                    'seoMetaResourceTemplateId' => null,
                    'resourceTemplateOptions' => [],
                    'locale' => 'en',
                    'priority' => '0.9',
                    'priorityAction' => 'force',
                    'title' => 'Workspace record SEO',
                    'titleAction' => 'force',
                    'description' => 'Workspace SEO description',
                    'descriptionAction' => 'force',
                    'descriptionMaxLength' => '155',
                    'keywords' => ['workspace'],
                    'keywordsAction' => 'replace',
                    'canonicalUrl' => 'https://example.test/news/workspace-news-entry',
                    'canonicalUrlAction' => 'force',
                    'robots' => 'index,follow',
                    'robotsAction' => 'embedded',
                    'jsonLd' => ['@type' => 'NewsArticle'],
                    'jsonLdAction' => 'replace',
                    'ogTitle' => 'Workspace OG',
                    'ogTitleAction' => 'force',
                    'ogDescription' => 'Workspace OG description',
                    'ogDescriptionAction' => 'force',
                    'ogType' => 'article',
                    'ogTypeAction' => 'force',
                    'ogUrl' => 'https://example.test/news/workspace-news-entry',
                    'ogUrlAction' => 'force',
                    'ogImage' => null,
                    'ogImageAction' => 'resource_or_embedded',
                    'twitterTitle' => 'Workspace Twitter',
                    'twitterTitleAction' => 'force',
                    'twitterDescription' => 'Workspace Twitter description',
                    'twitterDescriptionAction' => 'force',
                    'twitterImage' => null,
                    'twitterImageAction' => 'resource_or_embedded',
                ],
            ],
        ],
    ]);

    $save
        ->assertOk()
        ->assertJsonPath('resources.publication.title', 'Workspace draft title')
        ->assertJsonPath('pageSettings.record.seo.title', 'Workspace record SEO')
        ->assertJsonPath('runtimeData.seo.title', 'Workspace record SEO');

    $publication->refresh();

    expect($publication->title)->toBe('Original news entry');
    expect($publication->excerpt)->toBe('Original excerpt');
    expect($publication->content)->toBe(workspaceAwareRichTextDocument('Original body'));

    $defaultResolved = $this->getJson('/api/photon/v1/pages/resolve?path=/news/workspace-news-entry')
        ->assertOk()
        ->assertJsonPath('resources.publication.title', 'Original news entry')
        ->json();

    expect(data_get($defaultResolved, 'pageSettings.record.seo.title'))
        ->not->toBe('Workspace record SEO');

    $this->getJson('/api/photon/v1/pages/resolve?path=/news/workspace-news-entry&workspace[profileId]=' . urlencode($workspace['profileId']) . '&workspace[branch]=draft')
        ->assertOk()
        ->assertJsonPath('resources.publication.title', 'Workspace draft title')
        ->assertJsonPath('pageSettings.record.seo.title', 'Workspace record SEO')
        ->assertJsonPath('runtimeData.seo.title', 'Workspace record SEO');
});

function makeWorkspaceAwareAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @return array{profileId: string, branch: string, headRevisionId: string}
 */
function createWorkspaceAwareProfile(): array
{
    $actor = ['id' => 'workspace-aware-test', 'type' => 'test', 'label' => 'Workspace Aware Test'];
    $manager = app(WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Workspace Aware Profile',
        WebsiteProfileSource::fromArray(['type' => 'blank']),
        $actor,
    );
    $profileId = (string) $created['profile']['id'];

    $branch = $manager->createBranch(
        $profileId,
        'draft',
        is_string($created['revision']['id'] ?? null) ? $created['revision']['id'] : null,
        $actor,
    );

    return [
        'profileId' => $profileId,
        'branch' => 'draft',
        'headRevisionId' => (string) $branch['headRevisionId'],
    ];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createWorkspaceAwarePublication(array $attributes): Publication
{
    /** @var Publication $publication */
    $publication = app(ProjectorContext::class)->applying(fn () => Publication::query()->create([
        'id' => (string) Str::uuid(),
        'entity_code' => 'news',
        'title' => 'Publication',
        'slug' => (string) Str::uuid(),
        'excerpt' => null,
        'content' => workspaceAwareRichTextDocument('Body'),
        'status' => PublicationStatus::PUBLISHED,
        'published_at' => now(),
        'current_payload' => [],
        ...$attributes,
    ]));

    return $publication;
}

/**
 * @return array<string, mixed>
 */
function workspaceAwareRichTextDocument(string $text): array
{
    return [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $text,
                    ],
                ],
            ],
        ],
    ];
}
