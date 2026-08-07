<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Photon\Models\PhotonDocument;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Models\SettingsView;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Models\SeoPage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config()->set('media-library.disk_name', 'public');
    config()->set('photon.asset_disk', 'public');
    Storage::fake('public');
});

it('creates and resolves static photon pages through the new pages api', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $response = $this->postJson('/api/photon/v1/pages', [
        'name' => 'About Us',
        'route' => 'about',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('page.name', 'About Us')
        ->assertJsonPath('page.route', '/about')
        ->assertJsonPath('page.canDuplicate', true)
        ->assertJsonPath('document.route', '/about')
        ->assertJsonPath('resources', []);

    $this->getJson('/api/photon/v1/pages/resolve?path=/about')
        ->assertOk()
        ->assertJsonPath('page.name', 'About Us')
        ->assertJsonPath('page.canDuplicate', true)
        ->assertJsonPath('document.route', '/about')
        ->assertJsonPath('resources', []);
});

it('updates static page name and path through page settings', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'About Us',
        'route' => 'about',
    ])->assertCreated()->json();

    $document = $created['document'];
    $document['blocks'] = [];

    $saved = $this->putJson('/api/photon/v1/pages/'.rawurlencode($created['page']['key']), [
        'path' => '/about',
        'document' => $document,
        'resources' => [],
        'pageSettings' => [
            'page' => [
                'name' => 'About the Team',
                'path' => '/about-team',
            ],
        ],
        'expectedAggregateVersion' => $created['metadataBaseline']['expectedAggregateVersion'],
    ]);

    $saved
        ->assertOk()
        ->assertJsonPath('page.name', 'About the Team')
        ->assertJsonPath('page.route', '/about-team')
        ->assertJsonPath('document.name', 'About the Team')
        ->assertJsonPath('document.route', '/about-team')
        ->assertJsonPath('pageSettings.page.name', 'About the Team')
        ->assertJsonPath('pageSettings.page.path', '/about-team');

    $this->getJson('/api/photon/v1/pages/resolve?path=/about')
        ->assertNotFound();

    $this->getJson('/api/photon/v1/pages/resolve?path=/about-team')
        ->assertOk()
        ->assertJsonPath('page.name', 'About the Team')
        ->assertJsonPath('document.route', '/about-team');

    $storedDocument = DocumentView::query()
        ->where('page_key', $created['page']['key'])
        ->firstOrFail();

    expect($storedDocument->document_payload['name'] ?? null)->toBe('About the Team');
    expect($storedDocument->document_payload['route'] ?? null)->toBe('/about-team');
});

it('searches static pages and publication pages with stable target ids', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Logistics',
        'route' => 'logistics',
    ])->assertCreated()->json();

    $document = [
        ...$created['document'],
        'blocks' => [
            [
                'id' => 'operations-hero',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'eyebrow' => 'Operations',
                    'title' => 'Freight search corridor',
                    'body' => 'Freight search corridor handles bonded cargo and warehouse search routing.',
                    'primaryLabel' => 'Talk to logistics',
                    'primaryHref' => '/contacts',
                    'secondaryLabel' => 'Warehouse tours',
                    'secondaryHref' => '/warehouse',
                    'spotlightLabel' => 'Coverage',
                    'spotlightValue' => 'Nationwide',
                ],
            ],
        ],
    ];

    $bodySnapshot = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePhotonBodySnapshotUpload('logistics-body.json', $document['blocks'])],
        ['HTTP_ACCEPT' => 'application/json'],
    )->assertCreated()->json('upload');

    $this->putJson('/api/photon/v1/pages/'.rawurlencode($created['page']['key']), [
        'path' => '/logistics',
        'document' => $document,
        'resources' => [],
        'pageSettings' => [],
        'site' => $created['site'],
        'bodySnapshot' => [
            'locale' => $created['collaboration']['body']['locale'] ?? 'ru',
            'temporaryUploadId' => $bodySnapshot['id'],
        ],
    ])->assertOk();

    createPublishedPublication([
        'entity_code' => 'news',
        'title' => 'Warehouse search bulletin',
        'slug' => 'warehouse-search-bulletin',
        'excerpt' => 'Coverage of warehouse search operations.',
        'content' => richTextDocument('Warehouse search bulletin details and routing notes.'),
    ]);

    $response = $this->getJson('/api/photon/v1/search?query=Warehouse search')
        ->assertOk();

    $results = collect($response->json('results'));

    expect($results->pluck('route')->all())->toContain('/logistics');
    expect($results->pluck('route')->all())->toContain('/news/warehouse-search-bulletin');

    $staticResult = $results->firstWhere('route', '/logistics');
    $publicationResult = $results->firstWhere('route', '/news/warehouse-search-bulletin');

    expect($staticResult)->not->toBeNull();
    expect($staticResult['targetId'])->toBe('operations-hero::body');
    expect($publicationResult)->not->toBeNull();
    expect($publicationResult['targetId'])->toBe('publication-article-shell::title');
    expect($publicationResult['pageKey'])->toBe('publication:news:single');
});

it('persists shared site settings and keeps site frame documents out of the page catalog', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    DB::table('photon_site_settings')->updateOrInsert(
        ['setting_key' => 'design'],
        [
            'payload' => json_encode([
                'bodyFontFamily' => 'ui-sans-serif, system-ui, sans-serif',
                'headingFontFamily' => 'ui-sans-serif, system-ui, sans-serif',
                'backgroundColor' => '#f8fafc',
                'surfaceColor' => '#ffffff',
                'textColor' => '#0f172a',
                'mutedTextColor' => '#64748b',
                'accentColor' => '#0f766e',
                'borderColor' => '#dbe4ee',
                'siteMaxWidth' => '1280px',
                'pageGutter' => '24px',
                'sectionGap' => '32px',
                'radius' => '24px',
                'headerOffset' => '0px',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    );

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Landing',
        'route' => '/landing',
    ])->assertCreated();

    $created
        ->assertJsonPath('site.regions.header.key', 'header')
        ->assertJsonPath('site.regions.footer.key', 'footer')
        ->assertJsonPath('site.settings.design.backgroundColor', '#081321')
        ->assertJsonPath('site.settings.design.surfaceColor', '#0f1b2d')
        ->assertJsonPath('site.settings.design.textColor', '#f8fbff');

    $saved = $this->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
        'path' => '/landing',
        'document' => $created->json('document'),
        'resources' => [],
        'pageSettings' => [],
        'site' => [
            'settings' => [
                'design' => [
                    'backgroundColor' => '#fff8f1',
                    'accentColor' => '#dc2626',
                ],
            ],
            'regions' => [
                'header' => [
                    'document' => [
                        ...$created->json('site.regions.header.document'),
                        'blocks' => [
                            [
                                ...$created->json('site.regions.header.document.blocks.0'),
                                'props' => [
                                    ...$created->json('site.regions.header.document.blocks.0.props'),
                                    'brandLabel' => 'Empart',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $saved
        ->assertOk()
        ->assertJsonPath('site.settings.design.backgroundColor', '#fff8f1')
        ->assertJsonPath('site.settings.design.accentColor', '#dc2626')
        ->assertJsonPath('site.settings.design.textColor', '#f8fbff')
        ->assertJsonPath('site.regions.header.document.blocks.0.props.brandLabel', 'Empart');

    $catalogKeys = collect($saved->json('pages'))->pluck('key')->all();

    expect($catalogKeys)->not->toContain('site:header');
    expect($catalogKeys)->not->toContain('site:footer');

    $storedHeader = PhotonDocument::query()
        ->where('document_key', 'site:header')
        ->firstOrFail();

    expect($storedHeader->document['blocks'][0]['props']['brandLabel']['values']['ru'] ?? null)
        ->toBe('Empart');

    expect(SettingsView::query()->findOrFail(Settings::DEFAULT_ID)->payload['design']['backgroundColor'] ?? null)
        ->toBe('#fff8f1');

    $this->getJson('/api/photon/v1/pages/resolve?path=/landing')
        ->assertOk()
        ->assertJsonPath('site.settings.design.backgroundColor', '#fff8f1')
        ->assertJsonPath('site.regions.header.document.blocks.0.props.brandLabel', 'Empart');
});

it('persists interaction surface site settings through the shared site settings extension', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Surface settings',
        'route' => '/surface-settings',
    ])->assertCreated();

    $created
        ->assertJsonPath('site.settings.interactionSurfaces.instances', [])
        ->assertJsonPath('site.settings.interactionSurfaces.intents', [])
        ->assertJsonPath('site.settings.interactionSurfaces.toastTemplates', []);

    $surfaceSettings = [
        'instances' => [
            'auth:default' => [
                'id' => 'auth:default',
                'definitionId' => 'auth.dialog',
                'label' => 'Default sign in',
                'props' => [
                    'title' => 'Sign in',
                    'description' => 'Sign in to continue.',
                ],
            ],
        ],
        'intents' => [
            'auth:sign-in' => [
                'intent' => 'auth:sign-in',
                'surfaceInstanceId' => 'auth:default',
            ],
        ],
        'toastTemplates' => [
            'photon:local-draft-reverted' => [
                'id' => 'photon:local-draft-reverted',
                'label' => 'Local draft reverted',
                'status' => 'info',
                'title' => 'Draft reset',
            ],
        ],
    ];

    $this->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
        'path' => '/surface-settings',
        'document' => $created->json('document'),
        'resources' => [],
        'pageSettings' => [],
        'site' => [
            'settings' => [
                'interactionSurfaces' => $surfaceSettings,
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('site.settings.interactionSurfaces.instances.auth:default.props.title', 'Sign in')
        ->assertJsonPath('site.settings.interactionSurfaces.intents.auth:sign-in.surfaceInstanceId', 'auth:default')
        ->assertJsonPath('site.settings.interactionSurfaces.toastTemplates.photon:local-draft-reverted.title', 'Draft reset');

    $this->getJson('/api/photon/v1/pages/resolve?path=/surface-settings')
        ->assertOk()
        ->assertJsonPath('site.settings.interactionSurfaces.instances.auth:default.props.description', 'Sign in to continue.')
        ->assertJsonPath('site.settings.interactionSurfaces.toastTemplates.photon:local-draft-reverted.status', 'info');

    expect(SettingsView::query()->findOrFail(Settings::DEFAULT_ID)->payload['interactionSurfaces'] ?? [])
        ->toMatchArray($surfaceSettings);
});

it('persists interaction action and component library site settings through shared extensions', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Action settings',
        'route' => '/action-settings',
    ])->assertCreated();

    $created
        ->assertJsonPath('site.settings.interactions.actionInstances', [])
        ->assertJsonPath('site.settings.interactions.triggerBindings', [])
        ->assertJsonPath('site.settings.interactions.guardInstances', [])
        ->assertJsonPath('site.settings.componentLibrary.items', []);

    $interactionSettings = [
        'actionInstances' => [
            'auth:publish-content' => [
                'id' => 'auth:publish-content',
                'definitionId' => 'auth.sign-in',
                'label' => 'Publish sign in',
                'props' => [
                    'title' => 'Sign in to publish',
                ],
                'presentation' => [
                    'type' => 'surface',
                    'intent' => 'auth:sign-in',
                    'overrides' => [
                        'description' => 'Publish requires an account.',
                    ],
                ],
            ],
        ],
        'triggerBindings' => [
            'article:publish' => [
                'slotId' => 'article.publish',
                'actionInstanceId' => 'auth:publish-content',
                'guardInstanceIds' => ['auth:required'],
            ],
        ],
        'guardInstances' => [
            'auth:required' => [
                'id' => 'auth:required',
                'definitionId' => 'auth.required',
                'label' => 'Require account',
            ],
        ],
    ];
    $componentLibrarySettings = [
        'items' => [
            'component:hero' => [
                'id' => 'component:hero',
                'label' => 'Hero',
                'blocks' => [
                    [
                        'id' => 'hero-source',
                        'module' => 'photon-system',
                        'type' => 'split-layout',
                        'props' => [
                            'title' => 'Reusable hero',
                        ],
                    ],
                ],
            ],
        ],
    ];

    $this->putJson('/api/photon/v1/pages/'.rawurlencode($created->json('page.key')), [
        'path' => '/action-settings',
        'document' => $created->json('document'),
        'resources' => [],
        'pageSettings' => [],
        'site' => [
            'settings' => [
                'interactions' => $interactionSettings,
                'componentLibrary' => $componentLibrarySettings,
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('site.settings.interactions.actionInstances.auth:publish-content.props.title', 'Sign in to publish')
        ->assertJsonPath('site.settings.interactions.triggerBindings.article:publish.actionInstanceId', 'auth:publish-content')
        ->assertJsonPath('site.settings.interactions.guardInstances.auth:required.definitionId', 'auth.required')
        ->assertJsonPath('site.settings.componentLibrary.items.component:hero.blocks.0.props.title', 'Reusable hero');

    $this->getJson('/api/photon/v1/pages/resolve?path=/action-settings')
        ->assertOk()
        ->assertJsonPath('site.settings.interactions.actionInstances.auth:publish-content.presentation.overrides.description', 'Publish requires an account.')
        ->assertJsonPath('site.settings.componentLibrary.items.component:hero.label', 'Hero');

    $settingsView = SettingsView::query()->findOrFail(Settings::DEFAULT_ID);

    expect($settingsView->payload['interactions'] ?? [])
        ->toMatchArray($interactionSettings);
    expect($settingsView->payload['componentLibrary'] ?? [])
        ->toMatchArray($componentLibrarySettings);
});

it('persists seo page settings for static pages and keeps seo path synced on rename', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'About Us',
        'route' => 'about',
    ])->assertCreated()->json();

    $temporaryUpload = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePublicationBuilderPngUpload('seo-og-image.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )->assertCreated()->json('upload');

    $firstSave = $this->putJson('/api/photon/v1/pages/'.rawurlencode($created['page']['key']), [
        'path' => '/about',
        'document' => $created['document'],
        'resources' => [],
        'pageSettings' => [
            'page' => [
                'name' => 'About Us',
                'path' => '/about',
                'seo' => [
                    'id' => null,
                    'includeInSitemap' => false,
                    'seoMetaResourceTemplateId' => null,
                    'resourceTemplateOptions' => [],
                    'locale' => 'en',
                    'priority' => '0.8',
                    'priorityAction' => 'force',
                    'title' => 'About SEO Title',
                    'titleAction' => 'force',
                    'description' => 'About SEO Description',
                    'descriptionAction' => 'embedded',
                    'descriptionMaxLength' => '155',
                    'keywords' => ['about', 'team'],
                    'keywordsAction' => 'replace',
                    'canonicalUrl' => 'https://example.test/about',
                    'canonicalUrlAction' => 'force',
                    'robots' => 'index,follow',
                    'robotsAction' => 'embedded',
                    'jsonLd' => ['@type' => 'AboutPage'],
                    'jsonLdAction' => 'replace',
                    'ogTitle' => 'About OG Title',
                    'ogTitleAction' => 'force',
                    'ogDescription' => 'About OG Description',
                    'ogDescriptionAction' => 'embedded',
                    'ogType' => 'website',
                    'ogTypeAction' => 'embedded',
                    'ogUrl' => 'https://example.test/about',
                    'ogUrlAction' => 'force',
                    'ogImage' => temporaryUploadToPublicationBuilderMediaPayload($temporaryUpload),
                    'ogImageAction' => 'resource_or_embedded',
                    'twitterTitle' => 'About Twitter Title',
                    'twitterTitleAction' => 'force',
                    'twitterDescription' => 'About Twitter Description',
                    'twitterDescriptionAction' => 'embedded',
                    'twitterImage' => null,
                    'twitterImageAction' => 'resource_or_embedded',
                ],
            ],
        ],
    ]);

    $firstSave
        ->assertOk()
        ->assertJsonPath('pageSettings.page.seo.includeInSitemap', false)
        ->assertJsonPath('pageSettings.page.seo.title', 'About SEO Title')
        ->assertJsonPath('pageSettings.page.seo.ogImage.temporaryUploadId', null)
        ->assertJsonPath('runtimeData.seo.title', 'About SEO Title');

    $seoPageId = $firstSave->json('pageSettings.page.seo.id');

    expect($seoPageId)->toBeString()->not->toBe('');

    /** @var SeoPage $seoPage */
    $seoPage = SeoPage::query()
        ->with('seoMeta')
        ->findOrFail($seoPageId);

    expect($seoPage->path)->toBe('/about');
    expect($seoPage->include_in_sitemap)->toBeFalse();
    expect($seoPage->seoMeta?->title)->toBe('About SEO Title');
    expect($seoPage->seoMeta?->keywords)->toBe(['about', 'team']);
    expect($seoPage->seoMeta?->canonical_url)->toBe('https://example.test/about');
    expect($seoPage->seoMeta?->getMedia('seo_og_image'))->toHaveCount(1);
    expect(TemporaryUpload::query()->count())->toBe(0);

    $renamed = $this->putJson('/api/photon/v1/pages/'.rawurlencode($created['page']['key']), [
        'path' => '/about',
        'document' => $firstSave->json('document'),
        'resources' => [],
        'pageSettings' => [
            'page' => [
                'name' => 'About Company',
                'path' => '/about-company',
                'seo' => [
                    ...$firstSave->json('pageSettings.page.seo'),
                    'resourceTemplateOptions' => [],
                ],
            ],
        ],
        'expectedAggregateVersion' => $firstSave->json('metadataBaseline.expectedAggregateVersion'),
    ]);

    $renamed
        ->assertOk()
        ->assertJsonPath('page.route', '/about-company')
        ->assertJsonPath('pageSettings.page.seo.id', $seoPageId)
        ->assertJsonPath('runtimeData.seo.title', 'About SEO Title');

    expect(SeoPage::query()->count())->toBe(1);
    expect(SeoPage::query()->findOrFail($seoPageId)->path)->toBe('/about-company');

    $this->getJson('/api/photon/v1/pages/resolve?path=/about-company')
        ->assertOk()
        ->assertJsonPath('pageSettings.page.seo.id', $seoPageId)
        ->assertJsonPath('pageSettings.page.seo.title', 'About SEO Title')
        ->assertJsonPath('runtimeData.seo.title', 'About SEO Title');
});

it('applies publication template edits globally while persisting content edits only to the current slug', function () {
    Sanctum::actingAs(makePhotonAdminUser());

    $currentPublication = createPublishedPublication([
        'entity_code' => 'news',
        'title' => 'Current news entry',
        'slug' => 'current-news-entry',
        'excerpt' => 'Current excerpt',
        'content' => richTextDocument('Current body'),
    ]);

    $otherPublication = createPublishedPublication([
        'entity_code' => 'news',
        'title' => 'Other news entry',
        'slug' => 'other-news-entry',
        'excerpt' => 'Other excerpt',
        'content' => richTextDocument('Other body'),
    ]);

    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path=/news/current-news-entry')
        ->assertOk()
        ->assertJsonPath('page.key', 'publication:news:single')
        ->assertJsonPath('page.canDuplicate', false)
        ->assertJsonPath(
            'document.blocks.0.bindings.content.adapter',
            'publication-photon::rich-content-json',
        )
        ->assertJsonPath('resources.publication.title', 'Current news entry')
        ->json();

    $temporaryUpload = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePublicationBuilderPngUpload('publication-cover.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )->assertCreated()->json('upload');

    $document = $resolved['document'];
    $document['blocks'][0]['props']['backLabel'] = 'Back to newsroom';

    $updatedContent = richTextDocument('Updated current body');

    $saveResponse = $this->putJson('/api/photon/v1/pages/'.rawurlencode('publication:news:single'), [
        'path' => '/news/current-news-entry',
        'document' => $document,
        'resources' => [
            'publication' => [
                'title' => 'Updated current headline',
                'excerpt' => 'Updated current excerpt',
                'content' => $updatedContent,
                'previewImage' => temporaryUploadToPublicationBuilderMediaPayload($temporaryUpload),
            ],
        ],
    ]);

    $saveResponse
        ->assertOk()
        ->assertJsonPath('document.blocks.0.props.backLabel', 'Back to newsroom')
        ->assertJsonPath('resources.publication.title', 'Updated current headline')
        ->assertJsonPath('resources.publication.excerpt', 'Updated current excerpt');

    $currentPublication->refresh();
    $otherPublication->refresh();

    expect($currentPublication->title)->toBe('Updated current headline');
    expect($currentPublication->slug)->toBe('current-news-entry');
    expect($currentPublication->excerpt)->toBe('Updated current excerpt');
    expect($currentPublication->content)->toBe($updatedContent);
    expect($currentPublication->getMedia('preview_image'))->toHaveCount(1);

    expect($otherPublication->title)->toBe('Other news entry');
    expect($otherPublication->excerpt)->toBe('Other excerpt');
    expect($otherPublication->content)->toMatchArray(richTextDocument('Other body'));
    expect($otherPublication->getMedia('preview_image'))->toHaveCount(0);

    $storedTemplate = PhotonDocument::query()
        ->where('document_key', 'publication:news:single')
        ->firstOrFail();

    expect($storedTemplate->route)->toBe('/news/{slug}');
    expect($storedTemplate->document['blocks'][0]['props']['backLabel']['values']['ru'] ?? null)
        ->toBe('Back to newsroom');

    $this->getJson('/api/photon/v1/pages/resolve?path=/news/other-news-entry')
        ->assertOk()
        ->assertJsonPath('document.blocks.0.props.backLabel', 'Back to newsroom')
        ->assertJsonPath('resources.publication.title', 'Other news entry')
        ->assertJsonPath('resources.publication.excerpt', 'Other excerpt');

    expect(TemporaryUpload::query()->count())->toBe(0);
});

it('persists publication template and record seo scopes while resolving merged runtime seo', function () {
    Sanctum::actingAs(makePhotonAdminUser());
    $templateName = PublicationEntityRegistry::label('news').' Шаблон статьи';

    $currentPublication = createPublishedPublication([
        'entity_code' => 'news',
        'title' => 'Current news entry',
        'slug' => 'current-news-entry',
        'excerpt' => 'Current excerpt',
    ]);

    $otherPublication = createPublishedPublication([
        'entity_code' => 'news',
        'title' => 'Other news entry',
        'slug' => 'other-news-entry',
        'excerpt' => 'Other excerpt',
    ]);

    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path=/news/current-news-entry')
        ->assertOk()
        ->assertJsonPath('pageSettings.template.name', $templateName)
        ->assertJsonPath('pageSettings.record.path', '/news/current-news-entry')
        ->json();

    $saveResponse = $this->putJson('/api/photon/v1/pages/'.rawurlencode('publication:news:single'), [
        'path' => '/news/current-news-entry',
        'document' => $resolved['document'],
        'resources' => $resolved['resources'],
        'pageSettings' => [
            'template' => [
                'seo' => [
                    'id' => null,
                    'entityCode' => 'news',
                    'globalTemplateOptions' => [],
                    'seoMetaGlobalTemplateId' => null,
                    'priority' => '0.6',
                    'priorityAction' => 'force',
                    'title' => '{{ title }} | News Builder',
                    'titleAction' => 'force',
                    'description' => '{{ excerpt ?? title }}',
                    'descriptionAction' => 'embedded',
                    'descriptionMaxLength' => '155',
                    'keywords' => ['news', 'builder'],
                    'keywordsAction' => 'replace',
                    'canonicalUrl' => '/news/{{ slug }}',
                    'canonicalUrlAction' => 'force',
                    'robots' => 'index,follow',
                    'robotsAction' => 'embedded',
                    'jsonLd' => ['@type' => 'Article'],
                    'jsonLdAction' => 'replace',
                    'ogTitle' => '{{ title }} | News Builder',
                    'ogTitleAction' => 'force',
                    'ogDescription' => '{{ excerpt ?? title }}',
                    'ogDescriptionAction' => 'embedded',
                    'ogType' => 'article',
                    'ogTypeAction' => 'force',
                    'ogUrl' => '/news/{{ slug }}',
                    'ogUrlAction' => 'force',
                    'ogImage' => null,
                    'ogImageAction' => 'resource_or_embedded',
                    'twitterTitle' => '{{ title }} | News Builder',
                    'twitterTitleAction' => 'force',
                    'twitterDescription' => '{{ excerpt ?? title }}',
                    'twitterDescriptionAction' => 'embedded',
                    'twitterImage' => null,
                    'twitterImageAction' => 'resource_or_embedded',
                ],
            ],
            'record' => [
                'path' => '/news/current-news-entry',
                'seo' => [
                    'id' => null,
                    'seoMetaResourceTemplateId' => null,
                    'resourceTemplateOptions' => [],
                    'locale' => 'en',
                    'priority' => '0.9',
                    'priorityAction' => 'force',
                    'title' => 'Current record SEO override',
                    'titleAction' => 'force',
                    'description' => 'Current record SEO description',
                    'descriptionAction' => 'force',
                    'descriptionMaxLength' => '155',
                    'keywords' => ['current', 'override'],
                    'keywordsAction' => 'replace',
                    'canonicalUrl' => 'https://example.test/news/current-news-entry',
                    'canonicalUrlAction' => 'force',
                    'robots' => 'index,follow',
                    'robotsAction' => 'embedded',
                    'jsonLd' => ['@type' => 'NewsArticle'],
                    'jsonLdAction' => 'replace',
                    'ogTitle' => 'Current OG Override',
                    'ogTitleAction' => 'force',
                    'ogDescription' => 'Current OG Description',
                    'ogDescriptionAction' => 'force',
                    'ogType' => 'article',
                    'ogTypeAction' => 'force',
                    'ogUrl' => 'https://example.test/news/current-news-entry',
                    'ogUrlAction' => 'force',
                    'ogImage' => null,
                    'ogImageAction' => 'resource_or_embedded',
                    'twitterTitle' => 'Current Twitter Override',
                    'twitterTitleAction' => 'force',
                    'twitterDescription' => 'Current Twitter Description',
                    'twitterDescriptionAction' => 'force',
                    'twitterImage' => null,
                    'twitterImageAction' => 'resource_or_embedded',
                ],
            ],
        ],
    ]);

    $saveResponse
        ->assertOk()
        ->assertJsonPath('pageSettings.template.seo.title', '{{ title }} | News Builder')
        ->assertJsonPath('pageSettings.record.seo.title', 'Current record SEO override')
        ->assertJsonPath('runtimeData.seo.title', 'Current record SEO override')
        ->assertJsonPath('runtimeData.seo.description', 'Current record SEO description');

    $currentPublication->refresh();
    $otherPublication->refresh();

    expect($currentPublication->seoMeta()->first()?->title)->toBe('Current record SEO override');

    /** @var SeoMetaResourceTemplate $template */
    $template = SeoMetaResourceTemplate::query()
        ->where('resource_type', Publication::class)
        ->where('scope_key', 'entity_code')
        ->where('scope_value', 'news')
        ->firstOrFail();

    expect($template->title)->toBe('{{ title }} | News Builder');
    expect($template->og_type?->value ?? $template->og_type)->toBe('article');

    $this->getJson('/api/photon/v1/pages/resolve?path=/news/other-news-entry')
        ->assertOk()
        ->assertJsonPath('pageSettings.template.seo.title', '{{ title }} | News Builder')
        ->assertJsonPath('runtimeData.seo.title', 'Other news entry | News Builder')
        ->assertJsonPath('runtimeData.seo.description', 'Other excerpt');
});

function makePhotonAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createPublishedPublication(array $attributes): Publication
{
    $publicationId = (string) Str::uuid7();
    $entityCode = (string) ($attributes['entity_code'] ?? 'news');
    $slug = (string) ($attributes['slug'] ?? Str::uuid());
    $payload = PublicationPayload::normalize([
        'locales' => [
            'en' => [
                'title' => $attributes['title'] ?? 'Publication',
                'excerpt' => $attributes['excerpt'] ?? null,
                'content' => $attributes['content'] ?? richTextDocument('Body'),
            ],
        ],
    ]);

    app(CommandBus::class)->dispatch(new CreatePublication(
        aggregateId: $publicationId,
        entityCode: $entityCode,
        slug: $slug,
        payload: $payload,
        expectedAggregateVersion: 0,
    ));
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));

    return Publication::query()->findOrFail($publicationId);
}

function fakePublicationBuilderPngUpload(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WnSUs0AAAAASUVORK5CYII=',
            true,
        ) ?: '',
    );
}

/**
 * @param  array<int, array<string, mixed>>  $blocks
 */
function fakePhotonBodySnapshotUpload(string $name, array $blocks): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        app(YDocSnapshotter::class)->encodeBlocks($blocks),
    );
}

/**
 * @return array<string, mixed>
 */
function richTextDocument(string $text): array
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

/**
 * @param  array<string, mixed>  $temporaryUpload
 * @return array<string, mixed>
 */
function temporaryUploadToPublicationBuilderMediaPayload(array $temporaryUpload): array
{
    return [
        'kind' => 'media',
        'url' => $temporaryUpload['url'],
        'previewUrl' => $temporaryUpload['previewUrl'] ?? $temporaryUpload['url'],
        'temporaryUploadId' => $temporaryUpload['id'],
        'mediaId' => null,
        'name' => $temporaryUpload['name'] ?? null,
        'fileName' => $temporaryUpload['fileName'] ?? null,
        'mimeType' => $temporaryUpload['mimeType'] ?? null,
        'size' => $temporaryUpload['size'] ?? null,
        'extension' => $temporaryUpload['extension'] ?? null,
        'width' => $temporaryUpload['width'] ?? null,
        'height' => $temporaryUpload['height'] ?? null,
        'context' => $temporaryUpload['context'] ?? null,
        'expiresAt' => $temporaryUpload['expiresAt'] ?? null,
        'uploadedAt' => $temporaryUpload['uploadedAt'] ?? null,
    ];
}
