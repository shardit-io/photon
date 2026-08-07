<?php

declare(strict_types=1);

namespace Tests\Doubles\PhotonShadow {
    use Init\Photon\Profiles\Data\WebsiteProfileDashboardScope;
    use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
    use Init\Photon\Profiles\Services\WebsiteProfileManager;

    /**
     * Minimal in-memory profile manager double for A1/P3b. Self-contained (does
     * not reuse the legacy harness in photon_profile_workspace_test.php, which is
     * pre-existing-broken against the current signatures) so the shadow-save
     * behaviour can be verified in isolation. Every method the page-save path
     * touches is overridden, so the real constructor collaborators are not needed.
     */
    class ShadowProfileManagerDouble extends WebsiteProfileManager
    {
        /** @var array<string, mixed> */
        public static array $profile = [];

        public function __construct() {}

        public function seedHome(): void
        {
            self::$profile = [
                'status' => 'active',
                'active_branch' => 'main',
                'main_branch_locked' => false,
                'branches' => [
                    'main' => ['name' => 'main', 'head_revision_id' => 'rev-1', 'is_locked' => false],
                    'feature' => ['name' => 'feature', 'head_revision_id' => 'rev-1', 'is_locked' => false],
                ],
                'revisions' => [
                    'rev-1' => [
                        'id' => 'rev-1',
                        'branch' => 'main',
                        'snapshot' => [
                            'pages' => [
                                'home' => [
                                    'document' => [
                                        'locales' => [
                                            'en' => [
                                                'id' => 'home',
                                                'name' => 'Home',
                                                'route' => '/',
                                                'updatedAt' => '2026-06-12T00:00:00.000Z',
                                                'blocks' => [],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'site' => ['regions' => [], 'settings' => []],
                            'seo' => [],
                            'settings' => [],
                            'meta' => [],
                        ],
                    ],
                ],
            ];
        }

        public function resolveWorkspace(
            WebsiteProfileWorkspace $workspace,
            ?WebsiteProfileDashboardScope $dashboardScope = null,
        ): array {
            $branch = self::$profile['branches'][$workspace->branch];
            $revision = self::$profile['revisions'][$branch['head_revision_id']];

            return [
                'workspace' => [
                    'profileId' => $workspace->profileId,
                    'branch' => $workspace->branch,
                    'revisionId' => null,
                    'headRevisionId' => $branch['head_revision_id'],
                    'readonly' => false,
                ],
                'profile' => ['id' => $workspace->profileId, 'status' => 'active', 'branchPolicies' => ['mainLocked' => false]],
                'branch' => $branch,
                'revision' => $revision,
                'snapshot' => $revision['snapshot'],
                'capabilities' => [
                    'canEdit' => true, 'canCommit' => true, 'canBranch' => true, 'canMerge' => true,
                    'canEditMain' => true, 'isReadonlyRevision' => false, 'isMainLocked' => false,
                ],
            ];
        }

        public function commitWorkspace(
            WebsiteProfileWorkspace $workspace,
            array $tree,
            array $actor = [],
            string $message = 'Profile update',
            array $changeSummary = [],
            ?string $expectedHeadRevisionId = null,
        ): array {
            $next = 'rev-'.(count(self::$profile['revisions']) + 1);
            self::$profile['revisions'][$next] = ['id' => $next, 'branch' => $workspace->branch, 'snapshot' => $tree];
            self::$profile['branches'][$workspace->branch]['head_revision_id'] = $next;

            return ['workspace' => $workspace->toArray(), 'revision' => self::$profile['revisions'][$next], 'snapshot' => $tree];
        }

        public function activeWorkspace(?string $profileId = null): array
        {
            return ['profileId' => 'profile-9', 'branch' => 'main', 'revisionId' => null, 'readonly' => false];
        }
    }
}

namespace {
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Config;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Storage;
    use Init\Photon\Contracts\PhotonAuthorizer;
    use Init\Photon\Contracts\PhotonMutationAccess;
    use Init\Photon\Data\PhotonDocumentData;
    use Init\Photon\Pages\Commands\AppendDocumentBody;
    use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
    use Init\Photon\Pages\Crdt\YDocSnapshotter;
    use Init\Photon\Pages\Models\DocumentBranchDraft;
    use Init\Photon\Pages\Services\PhotonPageManager;
    use Init\Photon\Pages\Support\DocumentBranchDraftStore;
    use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
    use Init\Photon\Pages\Support\ProfileShadowDocument;
    use Init\Photon\Pages\Views\DocumentBodyView;
    use Init\Photon\Pages\Views\DocumentView;
    use Init\Photon\Profiles\Services\WebsiteProfileManager;
    use Init\Photon\VersionedState\CommandBus;
    use Init\Photon\VersionedState\EventStore;
    use Init\Photon\Workspace\PhotonWorkspace;
    use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;
    use Tests\Doubles\PhotonShadow\ShadowProfileManagerDouble;

    beforeEach(function (): void {
        config()->set('photon.manage_middleware', []);

        // The shadow reconcile's CreateDocument/Update/Append commands take the
        // dispatch-provided actor, but SaveDocumentDraft (the branch-draft producer)
        // re-authorizes through PhotonMutationAccess like the real HTTP save path —
        // bind permissive doubles so the non-HTTP harness can exercise it (in
        // production savePage already runs inside an authorized request).
        app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                return json_encode(['type' => 'TestActor', 'id' => 'shadow-1', 'label' => 'Shadow'], JSON_THROW_ON_ERROR);
            }
        });
        app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return true;
            }
        });

        Config::set('filesystems.disks.blob-permanent', [
            'driver' => 'local',
            'root' => storage_path('framework/testing/disks/blob-permanent'),
            'url' => 'https://example.test/blob-permanent',
        ]);
        Config::set('photon.versioned_state.files.driver', 'local');
        Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
        Storage::fake('blob-permanent');

        app()->singleton(ShadowProfileManagerDouble::class, fn () => new ShadowProfileManagerDouble);
        app()->singleton(WebsiteProfileManager::class, fn () => app(ShadowProfileManagerDouble::class));
        ShadowProfileManagerDouble::$profile = [];
        app(ShadowProfileManagerDouble::class)->seedHome();
    });

    /**
     * Save the home page with non-empty blocks so the shadow body reconcile fires.
     */
    function shadowSaveHomeBlocks(array $blocks, string $stamp, string $expectedHeadRevisionId = 'rev-1'): array
    {
        return app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => $stamp, 'blocks' => $blocks,
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: $expectedHeadRevisionId,
            actor: ['id' => 'user-1'],
        );
    }

    function shadowBodyAggregateEventCount(string $bodyAggregateId): int
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'document_body')
            ->where('aggregate_id', $bodyAggregateId)
            ->count();
    }

    /**
     * Read the page node from the MOST RECENTLY committed tree snapshot (the
     * double records each commit's tree under revisions[]). Lets the P3c tests
     * assert on the durably-committed bodyRef sibling, not just a pending put.
     *
     * @return array<string, mixed>|null
     */
    function committedTreePageNode(string $pageKey): ?array
    {
        $revisions = ShadowProfileManagerDouble::$profile['revisions'] ?? [];
        $latest = end($revisions) ?: [];
        $node = $latest['snapshot']['pages'][$pageKey] ?? null;

        return is_array($node) ? $node : null;
    }

    /** Invoke the private P3c-read serve gate directly. */
    function p3cReadServe(PhotonWorkspace $ws, string $key, PhotonDocumentData $treeDoc): PhotonDocumentData
    {
        $mgr = app(PhotonPageManager::class);
        $method = (new ReflectionClass($mgr))->getMethod('maybeServeEsProfileBody');
        $method->setAccessible(true);

        return $method->invoke($mgr, $ws, $key, $treeDoc);
    }

    function shadowSaveHome(string $name, string $stamp): array
    {
        return app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => $stamp, 'blocks' => [],
            ]),
            pageSettings: ['page' => ['name' => $name, 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );
    }

    it('mirrors a profile page save onto an event-sourced shadow Document when es_profile_pages is on', function (): void {
        config()->set('photon.es_profile_pages', true);

        $saved = shadowSaveHome('Home (reconciled)', '2026-06-12T01:00:00.000Z');

        // Zero regression: the live profile-tree commit still produced a revision.
        expect($saved['revision']['id'])->toBe('rev-2');

        $view = DocumentView::query()
            ->where('page_key', ProfileShadowDocument::pageKey('profile-9', 'home'))
            ->first();

        expect($view)->not->toBeNull()
            ->and($view->id)->toBe(ProfileShadowDocument::documentId('profile-9', 'home'))
            // Body link populated → resolve controller's metadataBaseline precondition is met.
            ->and($view->body_aggregate_id)->not->toBeNull()
            // Real route preserved in the payload; the unique route COLUMN is namespaced.
            ->and($view->document_payload['route'] ?? null)->toBe('/')
            ->and($view->route)->toBe(ProfileShadowDocument::pageKey('profile-9', 'home'))
            ->and($view->current_payload['name'] ?? null)->toBe('Home (reconciled)')
            ->and($view->status)->toBe('published');
    });

    it('provisions no shadow Document when es_profile_pages is off', function (): void {
        config()->set('photon.es_profile_pages', false);

        $saved = shadowSaveHome('Home', '2026-06-12T02:00:00.000Z');

        expect($saved['revision']['id'])->toBe('rev-2') // live tree commit still happens
            ->and(DocumentView::query()->where('page_key', ProfileShadowDocument::pageKey('profile-9', 'home'))->exists())->toBeFalse();
    });

    it('accrues metadata history across profile saves', function (): void {
        config()->set('photon.es_profile_pages', true);

        shadowSaveHome('Home v1', '2026-06-12T03:00:00.000Z');

        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $versionAfterCreate = (int) DocumentView::query()->whereKey($documentId)->value('aggregate_version');

        // Head moved to rev-2 after the first commit.
        app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-12T03:05:00.000Z', 'blocks' => [],
            ]),
            pageSettings: ['page' => ['name' => 'Home v2', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-2',
            actor: ['id' => 'user-1'],
        );

        $view = DocumentView::query()->whereKey($documentId)->first();

        expect($view->current_payload['name'] ?? null)->toBe('Home v2')
            ->and((int) $view->aggregate_version)->toBeGreaterThan($versionAfterCreate);
    });

    it('mirrors a newly created profile page (createStaticPage) onto a shadow Document', function (): void {
        config()->set('photon.es_profile_pages', true);

        $created = app(PhotonPageManager::class)->createStaticPage(
            'Pricing',
            '/pricing',
            ['blocks' => []],
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        $key = (string) ($created['page']['key'] ?? '');
        $view = DocumentView::query()
            ->where('page_key', ProfileShadowDocument::pageKey('profile-9', $key))
            ->first();

        expect($key)->not->toBe('')
            ->and($view)->not->toBeNull()
            ->and($view->id)->toBe(ProfileShadowDocument::documentId('profile-9', $key))
            ->and($view->body_aggregate_id)->not->toBeNull()
            ->and($view->route)->toBe(ProfileShadowDocument::pageKey('profile-9', $key))
            ->and($view->document_payload['route'] ?? null)->toBe('/pricing');
    });

    it('reconciles the profile page body onto the shadow DocumentBody aggregate on first save', function (): void {
        config()->set('photon.es_profile_pages', true);

        $blocks = [
            ['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Reconciled body']],
            ['id' => 'hero-2', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Second section']],
        ];

        shadowSaveHomeBlocks($blocks, '2026-06-12T05:00:00.000Z');

        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $view = DocumentView::query()->whereKey($documentId)->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);
        $snapshot = $bodyView->locale_snapshots['en'] ?? null;

        expect($snapshot)->toBeArray()
            ->and($snapshot['size_bytes'] ?? 0)->toBeGreaterThan(0)
            // The metadata shadow stays blockless; the body lives on the body aggregate.
            ->and($view->current_payload['blocks'] ?? null)->toBe([]);

        // The persisted shadow blob is content-addressed (checksum + size match the
        // stored bytes) and round-trips to the saved page blocks.
        $blob = Storage::disk('blob-permanent')->get(
            substr((string) $snapshot['snapshot_url'], strpos((string) $snapshot['snapshot_url'], 'crdt-snapshots/')),
        );

        expect($snapshot['checksum'] ?? null)->toBe(hash('sha256', $blob))
            ->and((int) $snapshot['size_bytes'])->toBe(strlen($blob));

        $decoded = app(YDocSnapshotter::class)->decodeBlocks($blob);

        expect($decoded)->toHaveCount(2)
            ->and($decoded[0]['props']['title'] ?? null)->toBe('Reconciled body')
            ->and($decoded[1]['props']['title'] ?? null)->toBe('Second section');
    });

    it('does not append a duplicate body event when re-saving identical content', function (): void {
        config()->set('photon.es_profile_pages', true);

        $blocks = [
            ['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Stable body']],
        ];

        shadowSaveHomeBlocks($blocks, '2026-06-12T06:00:00.000Z', 'rev-1');

        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $bodyAggregateId = (string) DocumentView::query()->whereKey($documentId)->value('body_aggregate_id');
        $afterCreate = shadowBodyAggregateEventCount($bodyAggregateId);

        // Identical body content → checksum dedup → no new document_body event.
        shadowSaveHomeBlocks($blocks, '2026-06-12T06:05:00.000Z', 'rev-2');
        expect(shadowBodyAggregateEventCount($bodyAggregateId))->toBe($afterCreate);

        // Distinct body content DOES append a fresh snapshot event.
        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Changed body']]],
            '2026-06-12T06:10:00.000Z',
            'rev-3',
        );
        expect(shadowBodyAggregateEventCount($bodyAggregateId))->toBe($afterCreate + 1);
    });

    it('reconciles the body for a newly created profile page (createStaticPage)', function (): void {
        config()->set('photon.es_profile_pages', true);

        $created = app(PhotonPageManager::class)->createStaticPage(
            'Pricing',
            '/pricing',
            ['blocks' => [
                ['id' => 'plan', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Pricing hero']],
            ]],
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        $key = (string) ($created['page']['key'] ?? '');
        $view = DocumentView::query()
            ->where('page_key', ProfileShadowDocument::pageKey('profile-9', $key))
            ->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);

        expect($bodyView->locale_snapshots['en']['checksum'] ?? null)->toBeString()
            ->and($bodyView->locale_snapshots['en']['size_bytes'] ?? 0)->toBeGreaterThan(0);
    });

    it('provisions no shadow body when es_profile_pages is off even with blocks', function (): void {
        config()->set('photon.es_profile_pages', false);

        $saved = shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Off']]],
            '2026-06-12T07:00:00.000Z',
        );

        expect($saved['revision']['id'])->toBe('rev-2')
            ->and(DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->exists())->toBeFalse();
    });

    it('does not reconcile body onto the published shadow for an off-publish-branch save', function (): void {
        config()->set('photon.es_profile_pages', true);

        app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-12T08:00:00.000Z',
                'blocks' => [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Feature body']]],
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'feature'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        $view = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->first();

        // The metadata shadow is still provisioned, but the PUBLISHED body stays
        // empty — a feature-branch edit must not overwrite the published surface.
        expect($view)->not->toBeNull();

        $bodyView = DocumentBodyView::query()->find($view->body_aggregate_id);

        expect($bodyView)->not->toBeNull()
            ->and($bodyView->locale_snapshots ?? null)->toBe([]);
    });

    it('backfills published profile page bodies via the main-branch static enumeration', function (): void {
        // Seed the published tree with a real body so the backfill has content to
        // reconcile, then drive backfillProfileBodies (the artisan command engine).
        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Backfill me']]],
            '2026-06-12T09:00:00.000Z',
        );

        // The shadow does NOT exist yet (the save above ran with es_profile_pages
        // off) → backfill must CREATE it by enumerating main's static pages.
        $results = app(PhotonPageManager::class)->backfillProfileBodies('profile-9', false);

        expect($results)->toHaveKey('home')
            ->and($results['home'])->toBe('created');

        // Idempotent: a second pass changes nothing.
        $rerun = app(PhotonPageManager::class)->backfillProfileBodies('profile-9', false);
        expect($rerun['home'] ?? null)->toBe('unchanged');

        // The reconciled shadow body is non-empty and decodes to the saved block.
        $view = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);
        $snapshots = is_array($bodyView->locale_snapshots) ? $bodyView->locale_snapshots : [];

        expect($snapshots)->not->toBe([]);
    });

    it('dry-run backfill reports the plan without provisioning any shadow', function (): void {
        $results = app(PhotonPageManager::class)->backfillProfileBodies('profile-9', true);

        expect($results)->toHaveKey('home')
            ->and($results['home'])->toBe('created')
            ->and(DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->exists())->toBeFalse();
    });

    // --- A1/P3c (write-side) — page body reference on the tree node ----------

    it('stamps a body reference onto the tree node, pinned by the reconciled body checksum', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        $blocks = [
            ['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Referenced body']],
        ];

        shadowSaveHomeBlocks($blocks, '2026-06-12T10:00:00.000Z');

        $ref = committedTreePageNode('home')['bodyRef'] ?? null;

        // The reference is committed as a SIBLING of the embedded document, which
        // stays authoritative (the reference is dormant this slice).
        expect($ref)->toBeArray()
            ->and($ref['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', 'home'))
            ->and($ref['locale'] ?? null)->toBe('en')
            // First-ever save: the shadow is provisioned AFTER the commit, so at
            // stamp time there is no aggregate to denormalize yet (the keys are
            // present with null values — buildPageReference always emits them).
            ->and(array_key_exists('bodyAggregateId', $ref))->toBeTrue()
            ->and($ref['bodyAggregateId'])->toBeNull()
            ->and(array_key_exists('pinnedVersion', $ref))->toBeTrue()
            ->and($ref['pinnedVersion'])->toBeNull()
            ->and($ref['checksum'] ?? null)->toBeString();

        // The pin matches the body the post-commit reconcile actually stored.
        $view = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);

        expect($ref['checksum'])->toBe($bodyView->locale_snapshots['en']['checksum'] ?? null);

        // The embedded document body is untouched (still the source of truth).
        expect(committedTreePageNode('home')['document']['blocks'] ?? 'missing')->not->toBe('missing');
    });

    it('denormalizes the shadow body aggregate id and version onto the reference on a later save', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        $blocks = [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v1']]];
        shadowSaveHomeBlocks($blocks, '2026-06-12T11:00:00.000Z', 'rev-1');

        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $bodyAggregateId = (string) DocumentView::query()->whereKey($documentId)->value('body_aggregate_id');

        // Second save: the shadow now exists, so the reference denormalizes it.
        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v2']]],
            '2026-06-12T11:05:00.000Z',
            'rev-2',
        );

        $ref = committedTreePageNode('home')['bodyRef'] ?? null;

        expect($ref)->toBeArray()
            ->and($ref['bodyAggregateId'] ?? null)->toBe($bodyAggregateId)
            ->and($ref['pinnedVersion'] ?? null)->toBeInt();
    });

    it('stamps no reference when es_profile_page_refs is off', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', false);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'No ref']]],
            '2026-06-12T12:00:00.000Z',
        );

        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();
    });

    it('stamps no reference when es_profile_pages is off (the shadow would be dangling)', function (): void {
        config()->set('photon.es_profile_pages', false);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Dangling']]],
            '2026-06-12T13:00:00.000Z',
        );

        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();
    });

    it('stamps no reference for an off-publish-branch save', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-12T14:00:00.000Z',
                'blocks' => [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Feature ref']]],
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'feature'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();
    });

    it('stamps no reference when the body is empty', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHome('Home (empty body)', '2026-06-12T15:00:00.000Z');

        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();
    });

    it('round-trips the committed reference through the versioning bridge read path', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Round trip']]],
            '2026-06-12T16:00:00.000Z',
        );

        // A fresh read (no pending snapshot) resolves the committed tree and the
        // sibling key routes back through keyToSegments — proving the future
        // ref-aware serve can read what the write side stamped.
        $bridge = app(PhotonWorkspaceVersioningBridge::class);
        $ref = $bridge->getValue(new PhotonWorkspace(profileId: 'profile-9', branch: 'main'), 'page-ref:home');

        expect($ref)->toBeArray()
            ->and($ref['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', 'home'))
            ->and($ref['checksum'] ?? null)->toBeString();
    });

    it('stamps a body reference for a newly created profile page (createStaticPage)', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        $created = app(PhotonPageManager::class)->createStaticPage(
            'Pricing',
            '/pricing',
            ['blocks' => [
                ['id' => 'plan', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Pricing ref']],
            ]],
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        $key = (string) ($created['page']['key'] ?? '');
        $ref = committedTreePageNode($key)['bodyRef'] ?? null;

        // The create call site stamps the reference too (not only savePage).
        expect($key)->not->toBe('')
            ->and($ref)->toBeArray()
            ->and($ref['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', $key))
            ->and($ref['checksum'] ?? null)->toBeString();
    });

    it('moves the reference checksum when re-saved with changed content', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v1']]],
            '2026-06-12T17:00:00.000Z',
            'rev-1',
        );
        $checksumV1 = committedTreePageNode('home')['bodyRef']['checksum'] ?? null;

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v2 different']]],
            '2026-06-12T17:05:00.000Z',
            'rev-2',
        );
        $refV2 = committedTreePageNode('home')['bodyRef'] ?? null;

        // The checksum pins the ACTUAL saved content, not a stale value, and still
        // matches the body the reconcile stored for the new content.
        $view = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);

        expect($checksumV1)->toBeString()
            ->and($refV2['checksum'] ?? null)->toBeString()
            ->and($refV2['checksum'])->not->toBe($checksumV1)
            ->and($refV2['checksum'])->toBe($bodyView->locale_snapshots['en']['checksum'] ?? null);
    });

    it('clears a stale reference when the body is emptied on the publish branch', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        // First save stamps a real reference.
        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Has body']]],
            '2026-06-12T18:00:00.000Z',
            'rev-1',
        );
        expect(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();

        // Re-saving with an empty body clears the now-stale reference (to []), so
        // the node never points at gone content (head is rev-2 after the first save).
        app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-12T18:05:00.000Z', 'blocks' => [],
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-2',
            actor: ['id' => 'user-1'],
        );

        $ref = committedTreePageNode('home')['bodyRef'] ?? 'missing';

        expect($ref)->toBe([]);
    });

    it('pins the shadow Document version captured at stamp time on a later save', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v1']]],
            '2026-06-12T19:00:00.000Z',
            'rev-1',
        );

        // Version visible at the NEXT save's stamp time (stamp reads the prior
        // committed metadata version before this save's own update is dispatched).
        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $versionAtStamp = (int) DocumentView::query()->whereKey($documentId)->value('aggregate_version');

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'v2']]],
            '2026-06-12T19:05:00.000Z',
            'rev-2',
        );

        expect(committedTreePageNode('home')['bodyRef']['pinnedVersion'] ?? null)->toBe($versionAtStamp);
    });

    it('pins the reference checksum to the saved locale (non-default locale)', function (): void {
        config()->set('app.locale', 'ru');
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Тело']]],
            '2026-06-12T20:00:00.000Z',
        );

        $ref = committedTreePageNode('home')['bodyRef'] ?? null;
        $view = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->firstOrFail();
        $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);

        // The reference locale follows currentLocale() and its checksum matches the
        // body stored under that same locale — not a hardcoded 'en'.
        expect($ref['locale'] ?? null)->toBe('ru')
            ->and($ref['checksum'] ?? null)->toBe($bodyView->locale_snapshots['ru']['checksum'] ?? null);
    });

    // --- A1/P3c-read — reference-driven ES body serve --------------------------

    it('serves the ES body via the stored reference, independent of the embedded tree blocks', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        $blocks = [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Canonical body']]];
        shadowSaveHomeBlocks($blocks, '2026-06-12T21:00:00.000Z');

        config()->set('photon.es_profile_body', true);

        // The tree doc carries DIFFERENT blocks than were saved. With a valid
        // reference (checksum == the reconciled body), the serve still returns the
        // ES body — proving the gate is driven by the reference, NOT the embedded
        // tree blocks (the invariant the embedded-blocks drop will rely on).
        $treeDoc = PhotonDocumentData::createFromPayload([
            'id' => 'home', 'name' => 'Home', 'route' => '/',
            'blocks' => [['id' => 'stale', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'STALE embedded']]],
        ]);

        $served = p3cReadServe(new PhotonWorkspace(profileId: 'profile-9', branch: 'main'), 'home', $treeDoc);

        expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Canonical body');
    });

    it('falls back to the tree when the shadow body diverges from the reference pin', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        $blocks = [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Pinned v1']]];
        shadowSaveHomeBlocks($blocks, '2026-06-12T22:00:00.000Z');

        // Diverge the shadow body WITHOUT re-stamping the reference (an out-of-band
        // body change): the reference still pins v1, the body now holds v2.
        $documentId = ProfileShadowDocument::documentId('profile-9', 'home');
        $view = DocumentView::query()->whereKey($documentId)->firstOrFail();
        app(CommandBus::class)->dispatch(new AppendDocumentBody(
            documentId: $documentId,
            bodyAggregateId: (string) $view->body_aggregate_id,
            bodySnapshot: DocumentBodySnapshotInput::fromServerSnapshot('en', app(YDocSnapshotter::class)->encodeBlocks(
                [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Out-of-band v2']]],
            )),
        ));

        config()->set('photon.es_profile_body', true);
        $treeDoc = PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => $blocks]);

        $served = p3cReadServe(new PhotonWorkspace(profileId: 'profile-9', branch: 'main'), 'home', $treeDoc);

        // ref.checksum(v1) != stored body checksum(v2) => tree fallback, never the
        // un-pinned body.
        expect($served)->toBe($treeDoc);
    });

    it('serves via the P4b block-equality fallback when the page carries no reference', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', false); // no reference stamped on save

        $blocks = [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'No-ref body']]];
        shadowSaveHomeBlocks($blocks, '2026-06-12T23:00:00.000Z');

        config()->set('photon.es_profile_body', true);
        $treeDoc = PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => $blocks]);

        // No reference => the gate falls back to P4b byte-equality vs the tree body
        // (unchanged behavior) and serves the equal ES body.
        $served = p3cReadServe(new PhotonWorkspace(profileId: 'profile-9', branch: 'main'), 'home', $treeDoc);

        expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('No-ref body')
            ->and($served)->not->toBe($treeDoc);
    });

    it('uses the P4b fallback (not the reference checksum) when the reference locale differs from the serve locale', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);
        config()->set('app.locale', 'ru');

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Тело ru']]],
            '2026-06-13T00:00:00.000Z',
        );

        // Serve under a DIFFERENT locale: the reference pins 'ru', currentLocale is
        // now 'en'. The ref-checksum gate requires ref.locale === currentLocale, so
        // it is bypassed (had it run for 'en' it would find no 'en' snapshot and
        // return the tree). The P4b block-equality fallback assembles the body and
        // serves it when equal — proving locale mismatch takes the fallback path.
        config()->set('photon.es_profile_body', true);
        config()->set('app.locale', 'en');

        $ws = new PhotonWorkspace(profileId: 'profile-9', branch: 'main');
        $esBlocks = app(EventSourcedStaticPageRepository::class)->assemble(
            DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-9', 'home'))->firstOrFail(),
            'en',
        )->toArray()['blocks'] ?? [];
        $treeDoc = PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => $esBlocks]);

        $served = p3cReadServe($ws, 'home', $treeDoc);

        // Block-equality fallback served ES (a ref-checksum gate for 'en' would
        // have returned the tree, since there is no 'en' body snapshot).
        expect($served)->not->toBe($treeDoc)
            ->and($served->toArray()['blocks'])->toEqual($esBlocks);
    });

    it('serves the tree (never the stale ES body) when the reference was cleared by an emptied body', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Will be emptied']]],
            '2026-06-13T01:00:00.000Z',
            'rev-1',
        );

        // Empty the body on main → the reference is cleared to [] (the ES body
        // stays stale — the reconcile skips an empty body).
        app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-13T01:05:00.000Z', 'blocks' => [],
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: 'rev-2',
            actor: ['id' => 'user-1'],
        );

        config()->set('photon.es_profile_body', true);
        $ws = new PhotonWorkspace(profileId: 'profile-9', branch: 'main');
        $emptyTree = PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => []]);

        // Cleared ref ([]) → no ref-checksum gate → P4b byte-equality: the stale
        // (non-empty) ES body != the empty tree → tree served. The stale body is
        // never leaked.
        expect(p3cReadServe($ws, 'home', $emptyTree))->toBe($emptyTree);
    });

    // --- A1/P3c — reference-stamp backfill (drop prerequisite) ----------------

    it('backfills page references onto the tree and commits one revision, idempotently', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', false); // body reconciled, NO ref stamped on save

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Backfill ref me']]],
            '2026-06-13T02:00:00.000Z',
        );
        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();

        $revsBefore = count(ShadowProfileManagerDouble::$profile['revisions']);

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', false);

        expect($results['home'] ?? null)->toBe('stamped')
            // EXACTLY one new revision committed carrying the stamp (not zero, not two).
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']) - $revsBefore)->toBe(1)
            ->and(committedTreePageNode('home')['bodyRef']['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', 'home'))
            ->and(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();

        // Idempotent: a second pass stamps nothing and commits NO revision.
        $revsAfterFirst = count(ShadowProfileManagerDouble::$profile['revisions']);
        $rerun = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', false);

        expect($rerun['home'] ?? null)->toBe('unchanged')
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']))->toBe($revsAfterFirst);
    });

    it('dry-run reference backfill reports the plan without committing or stamping', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', false);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Plan only']]],
            '2026-06-13T03:00:00.000Z',
        );

        $headBefore = ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'];
        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', true);

        expect($results['home'] ?? null)->toBe('stamped')
            ->and(ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'])->toBe($headBefore)
            ->and(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull();
    });

    it('skips pages with an empty body during reference backfill', function (): void {
        config()->set('photon.es_profile_pages', true);

        // seedHome's home carries empty blocks → no body to reference.
        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', true);

        expect($results['home'] ?? null)->toBe('skipped');
    });

    it('bundles references for multiple pages into a SINGLE commit', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', false); // bodies reconciled, no refs stamped on save

        // Two static pages with bodies but no references (home + a created page).
        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Home body']]],
            '2026-06-13T04:00:00.000Z',
        );
        $created = app(PhotonPageManager::class)->createStaticPage(
            'Pricing',
            '/pricing',
            ['blocks' => [
                ['id' => 'plan', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Pricing body']],
            ]],
            workspace: new PhotonWorkspace(profileId: 'profile-9', branch: 'main'),
            expectedHeadRevisionId: ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'],
            actor: ['id' => 'user-1'],
        );
        $pricingKey = (string) ($created['page']['key'] ?? '');

        expect(committedTreePageNode('home')['bodyRef'] ?? null)->toBeNull()
            ->and(committedTreePageNode($pricingKey)['bodyRef'] ?? null)->toBeNull();

        $revsBefore = count(ShadowProfileManagerDouble::$profile['revisions']);

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', false);

        // BOTH pages stamped, bundled into exactly ONE revision.
        expect($results['home'] ?? null)->toBe('stamped')
            ->and($results[$pricingKey] ?? null)->toBe('stamped')
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']) - $revsBefore)->toBe(1)
            ->and(committedTreePageNode('home')['bodyRef']['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', 'home'))
            ->and(committedTreePageNode($pricingKey)['bodyRef']['documentId'] ?? null)->toBe(ProfileShadowDocument::documentId('profile-9', $pricingKey));
    });

    it('reports unchanged (no commit) for a page already carrying the correct reference', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_page_refs', true); // save stamps the ref already

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Pre-stamped']]],
            '2026-06-13T05:00:00.000Z',
        );
        expect(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();

        // The backfill (flag-agnostic) finds the page already correctly referenced.
        $revsBefore = count(ShadowProfileManagerDouble::$profile['revisions']);
        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', false);

        expect($results['home'] ?? null)->toBe('unchanged')
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']))->toBe($revsBefore);
    });

    // --- A1/P3c (drop) — embedded-blocks strip via --drop-embedded -------------

    it('strips the embedded blocks once ES holds the body, keeping the reference, idempotently', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_profile_page_refs', true);   // ref stamped + body reconciled on save
        config()->set('photon.es_profile_tree_refs_only', true); // strip allowed (serve honours ref-only nodes)

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Drop me']]],
            '2026-06-13T06:00:00.000Z',
        );
        // Pre-condition: the body is embedded AND referenced.
        expect(committedTreePageNode('home')['document']['blocks'] ?? [])->not->toBe([])
            ->and(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();

        $revsBefore = count(ShadowProfileManagerDouble::$profile['revisions']);
        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: false, dropEmbedded: true);

        // The blocks are dropped from the tree node; the reference survives (so the
        // serve still resolves the ES body) and exactly one revision is committed.
        expect($results['home'] ?? null)->toBe('stripped')
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']) - $revsBefore)->toBe(1)
            ->and(committedTreePageNode('home')['document']['blocks'] ?? 'missing')->toBe([])
            ->and(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();

        // Idempotent: a re-run sees empty embedded blocks → nothing to reference or
        // strip → skipped, no new revision, reference + body left intact.
        $revsAfter = count(ShadowProfileManagerDouble::$profile['revisions']);
        $rerun = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: false, dropEmbedded: true);

        expect($rerun['home'] ?? null)->toBe('skipped')
            ->and(count(ShadowProfileManagerDouble::$profile['revisions']))->toBe($revsAfter)
            ->and(committedTreePageNode('home')['document']['blocks'] ?? 'missing')->toBe([])
            ->and(committedTreePageNode('home')['bodyRef']['checksum'] ?? null)->toBeString();
    });

    it('dry-run --drop-embedded reports the strip without writing it', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_profile_page_refs', true);
        config()->set('photon.es_profile_tree_refs_only', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Plan strip']]],
            '2026-06-13T07:00:00.000Z',
        );
        $headBefore = ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'];

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: true, dropEmbedded: true);

        expect($results['home'] ?? null)->toBe('stripped')
            ->and(ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'])->toBe($headBefore)
            ->and(committedTreePageNode('home')['document']['blocks'] ?? [])->not->toBe([]); // still embedded
    });

    it('does NOT strip when es_profile_tree_refs_only is off (serve would not honour it)', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_profile_page_refs', true);
        config()->set('photon.es_profile_tree_refs_only', false); // strip coupled to serve flag → refused

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Keep embedded']]],
            '2026-06-13T08:00:00.000Z',
        );

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: false, dropEmbedded: true);

        // Reference already correct + strip refused → nothing to do.
        expect($results['home'] ?? null)->toBe('unchanged')
            ->and(committedTreePageNode('home')['document']['blocks'] ?? [])->not->toBe([]);
    });

    it('refuses to strip a real multi-locale page (canonical blocks, NOT projected)', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_profile_page_refs', true);
        config()->set('photon.es_profile_tree_refs_only', true);

        // Save the SAME block under two locales so the canonical tree node carries a
        // bilingual i18n leaf. The backfill iterates LOCALE-PROJECTED documents (en),
        // where the marker is collapsed away — the guard must read the CANONICAL
        // node to see the fr leaf, otherwise it would strip and orphan fr.
        $heroBlock = fn (string $title) => [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];

        config()->set('app.locale', 'en');
        shadowSaveHomeBlocks($heroBlock('Hello'), '2026-06-13T09:00:00.000Z');
        $headEn = ShadowProfileManagerDouble::$profile['branches']['main']['head_revision_id'];

        config()->set('app.locale', 'fr');
        shadowSaveHomeBlocks($heroBlock('Bonjour'), '2026-06-13T09:01:00.000Z', expectedHeadRevisionId: $headEn);

        // Sanity: the committed canonical node now carries a fr-localized leaf.
        config()->set('app.locale', 'en');
        expect(json_encode(committedTreePageNode('home')['document']['blocks'] ?? []))->toContain('fr');

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: false, dropEmbedded: true);

        // The multi-locale page is NOT stripped; its embedded blocks (incl. the fr
        // leaf) survive in the tree.
        expect(str_contains((string) ($results['home'] ?? ''), 'stripped'))->toBeFalse()
            ->and(committedTreePageNode('home')['document']['blocks'] ?? [])->not->toBe([])
            ->and(json_encode(committedTreePageNode('home')['document']['blocks'] ?? []))->toContain('fr');
    });

    it('refuses to strip when a parent flag (es_profile_body) is off — strip is coupled to serve', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', false); // serve would refuse a stripped node → must not strip
        config()->set('photon.es_profile_page_refs', true);
        config()->set('photon.es_profile_tree_refs_only', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Keep me']]],
            '2026-06-13T10:00:00.000Z',
        );

        $results = app(PhotonPageManager::class)->backfillProfileReferences('profile-9', dryRun: false, dropEmbedded: true);

        expect(str_contains((string) ($results['home'] ?? ''), 'stripped'))->toBeFalse()
            ->and(committedTreePageNode('home')['document']['blocks'] ?? [])->not->toBe([]);
    });

    // ---------------------------------------------------------------------------
    // A1/P4-profile live-save reconcile (Option A) — the additive dark branch-draft
    // PRODUCER. A non-main profile save additively records an ES branch draft after
    // the tree commit, behind es_profile_branch_draft. The tree stays authoritative;
    // the branch draft is dark until es_profile_branch_serve is flipped.
    // ---------------------------------------------------------------------------

    // A real UUID — photon_document_branch_drafts.profile_id is a uuid column (the
    // double's 'profile-9' placeholder is fine for the derived shadow id but not the
    // branch row). In production profileId is always a real profile UUID.
    const BRANCH_DRAFT_PROFILE = '0192a000-0000-7000-8000-000000000009';

    function shadowSaveBranchBlocks(array $blocks, string $stamp, string $branch, string $profileId, string $expectedHeadRevisionId = 'rev-1'): array
    {
        return app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => $stamp, 'blocks' => $blocks,
            ]),
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            path: '/',
            workspace: new PhotonWorkspace(profileId: $profileId, branch: $branch),
            expectedHeadRevisionId: $expectedHeadRevisionId,
            actor: ['id' => 'user-1'],
        );
    }

    function branchDraftRow(string $profileId, string $branch): ?DocumentBranchDraft
    {
        return DocumentBranchDraft::query()
            ->where('document_id', ProfileShadowDocument::documentId($profileId, 'home'))
            ->where('scope_id', DocumentBranchDraftStore::scopeId($profileId, $branch))
            ->first();
    }

    it('records an ES branch draft (with body) for a non-main profile save when es_profile_branch_draft is on', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_draft_body', true);
        config()->set('photon.es_profile_branch_draft', true);

        shadowSaveBranchBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Feature edit']]],
            '2026-06-14T09:00:00.000Z',
            'feature',
            BRANCH_DRAFT_PROFILE,
        );

        $row = branchDraftRow(BRANCH_DRAFT_PROFILE, 'feature');
        expect($row)->not->toBeNull();

        $bodyId = $row->draft_body_descriptor['body_aggregate_id'] ?? null;
        expect($bodyId)->toBeString()->and($bodyId)->not->toBe('');

        // The branch draft body is a DISTINCT per-branch aggregate (off the shadow's
        // shared, still-empty published body) holding THIS branch's blocks.
        $blocks = app(EventSourcedStaticPageRepository::class)->blocksForBodyAggregate($bodyId, 'en');
        expect($blocks[0]['props']['title'] ?? null)->toBe('Feature edit');
    });

    it('records no branch draft for a main-branch save (main goes live via the tree)', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_draft_body', true);
        config()->set('photon.es_profile_branch_draft', true);

        shadowSaveHomeBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Main edit']]],
            '2026-06-14T09:05:00.000Z',
        );

        // shadowSaveHomeBlocks saves on the double's default 'profile-9'/main.
        expect(branchDraftRow('profile-9', 'main'))->toBeNull();
    });

    it('records no branch draft when es_profile_branch_draft is off (no regression)', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_body', true);
        config()->set('photon.es_draft_body', true);
        config()->set('photon.es_profile_branch_draft', false);

        shadowSaveBranchBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Feature edit']]],
            '2026-06-14T09:10:00.000Z',
            'feature',
            BRANCH_DRAFT_PROFILE,
        );

        expect(branchDraftRow(BRANCH_DRAFT_PROFILE, 'feature'))->toBeNull();
    });

    it('records a metadata-only branch draft when es_draft_body is off', function (): void {
        config()->set('photon.es_profile_pages', true);
        config()->set('photon.es_profile_branch_draft', true);
        config()->set('photon.es_draft_body', false);

        shadowSaveBranchBlocks(
            [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Feature edit']]],
            '2026-06-14T09:15:00.000Z',
            'feature',
            BRANCH_DRAFT_PROFILE,
        );

        $row = branchDraftRow(BRANCH_DRAFT_PROFILE, 'feature');
        expect($row)->not->toBeNull()
            ->and($row->draft_body_descriptor)->toBeNull();
    });
}
