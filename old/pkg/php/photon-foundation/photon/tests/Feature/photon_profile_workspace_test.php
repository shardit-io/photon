<?php

namespace Tests\Doubles\Photon {
    use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
    use Init\Photon\Profiles\Services\WebsiteProfileManager;
    use Init\Photon\Data\PhotonDocumentData;
    use Init\Photon\Pages\Contracts\PhotonPageDefinition;
    use Init\Photon\Pages\Contracts\PhotonPageSettingsExtension;
    use Init\Photon\Pages\Support\PhotonPageRuntime;
    use Init\Photon\Workspace\PhotonWorkspaceContext;
    use Init\Photon\Workspace\PhotonWorkspaceStore;

    class StubWebsiteProfileManager extends WebsiteProfileManager
    {
        /**
         * @var array<string, array<string, mixed>>
         */
        public static array $profiles = [];

        /**
         * @var array<string, mixed>
         */
        public static array $projection = [];

        public function seed(string $profileId, array $state): void
        {
            self::$profiles[$profileId] = $state;

            if (($state['status'] ?? null) === 'active') {
                self::$projection = [
                    'profileId' => $profileId,
                    'branch' => $state['active_branch'] ?? 'main',
                    'revisionId' => null,
                    'readonly' => false,
                ];
            }
        }

        public function resolveWorkspace(WebsiteProfileWorkspace $workspace): array
        {
            $profile = self::$profiles[$workspace->profileId];
            $branch = $profile['branches'][$workspace->branch];
            $resolvedRevisionId = $workspace->revisionId ?? $branch['head_revision_id'];
            $revision = $profile['revisions'][$resolvedRevisionId];
            $readonly = $workspace->readonly || $workspace->revisionId !== null;
            $isLocked = (bool) ($branch['is_locked'] ?? false);

            return [
                'workspace' => [
                    'profileId' => $workspace->profileId,
                    'branch' => $workspace->branch,
                    'revisionId' => $workspace->revisionId,
                    'headRevisionId' => $branch['head_revision_id'],
                    'readonly' => $readonly,
                ],
                'profile' => [
                    'id' => $workspace->profileId,
                    'status' => $profile['status'] ?? 'inactive',
                    'branchPolicies' => [
                        'mainLocked' => $profile['main_branch_locked'] ?? false,
                    ],
                ],
                'branch' => $branch,
                'revision' => $revision,
                'snapshot' => $revision['snapshot'],
                'capabilities' => [
                    'canEdit' => ! $readonly && ! $isLocked,
                    'canCommit' => ! $readonly && ! $isLocked,
                    'canBranch' => true,
                    'canMerge' => true,
                    'canEditMain' => ! $isLocked,
                    'isReadonlyRevision' => $readonly,
                    'isMainLocked' => $profile['main_branch_locked'] ?? false,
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
            $profile = &self::$profiles[$workspace->profileId];
            $branch = &$profile['branches'][$workspace->branch];

            if ($expectedHeadRevisionId !== null && $expectedHeadRevisionId !== ($branch['head_revision_id'] ?? null)) {
                throw new \Init\Photon\Profiles\Exceptions\ProfileBranchHeadMismatchException(
                    $expectedHeadRevisionId,
                    is_string($branch['head_revision_id'] ?? null) ? $branch['head_revision_id'] : null,
                );
            }

            $nextRevisionId = 'rev-' . (count($profile['revisions']) + 1);
            $profile['revisions'][$nextRevisionId] = [
                'id' => $nextRevisionId,
                'branch' => $workspace->branch,
                'actor' => $actor,
                'message' => $message,
                'changeSummary' => $changeSummary,
                'snapshot' => $tree,
            ];
            $branch['head_revision_id'] = $nextRevisionId;

            return [
                'workspace' => $workspace->toArray(),
                'revision' => $profile['revisions'][$nextRevisionId],
                'snapshot' => $tree,
            ];
        }

        public function activeWorkspace(?string $profileId = null): array
        {
            return self::$projection;
        }
    }

    class PublicationArticlePageDefinition implements PhotonPageDefinition
    {
        public function __construct(
            protected PhotonWorkspaceContext $workspaceContext,
            protected PhotonWorkspaceStore $workspaceStore,
        ) {
        }

        public function key(): string
        {
            return 'publication:news:single';
        }

        public function name(): string
        {
            return 'News Article';
        }

        public function description(): ?string
        {
            return null;
        }

        public function group(): ?string
        {
            return 'Publication';
        }

        public function kind(): string
        {
            return 'template';
        }

        public function routePattern(): string
        {
            return '/articles/{slug}';
        }

        public function navigationRoute(): ?string
        {
            return '/articles/alpha';
        }

        public function canOpen(): bool
        {
            return true;
        }

        public function canDuplicate(): bool
        {
            return false;
        }

        public function matchesPath(string $path): ?array
        {
            if (preg_match('#^/articles/(?P<slug>[A-Za-z0-9-]+)$#', $path, $matches) !== 1) {
                return null;
            }

            return [
                'entityCode' => 'news',
                'slug' => $matches['slug'],
            ];
        }

        public function fallbackDocument(): PhotonDocumentData
        {
            return PhotonDocumentData::createFromPayload([
                'id' => 'publication-news-single',
                'name' => 'News Article',
                'route' => '/articles/{slug}',
                'updatedAt' => '2026-04-11T00:00:00.000Z',
                'blocks' => [
                    ['id' => 'article-fallback', 'module' => 'publication-demo', 'type' => 'article', 'props' => ['headline' => 'Fallback article']],
                ],
            ]);
        }

        public function resolveDocument(PhotonDocumentData $document, array $context): PhotonDocumentData
        {
            return PhotonDocumentData::createFromPayload([
                ...$document->toArray(),
                'name' => 'News Article',
                'route' => '/articles/' . $context['slug'],
            ]);
        }

        public function resolveResources(array $context): array
        {
            $workspace = $this->workspaceContext->current();

            return $this->workspaceStore->get(
                $workspace,
                'resource:publication:news:' . $context['slug'],
            ) ?? [];
        }

        public function persistResources(array $context, array $resources): void
        {
            $workspace = $this->workspaceContext->current();
            $this->workspaceStore->put(
                $workspace,
                'resource:publication:news:' . $context['slug'],
                $resources,
            );
        }

        public function prepareDocumentForSave(
            PhotonDocumentData $storedDocument,
            PhotonDocumentData $submittedDocument,
            array $context,
        ): PhotonDocumentData {
            return PhotonDocumentData::createFromPayload([
                ...$submittedDocument->toArray(),
                'name' => 'News Article',
                'route' => '/articles/{slug}',
            ]);
        }

        public function toCatalogItem(): array
        {
            return [
                'key' => $this->key(),
                'name' => $this->name(),
                'description' => null,
                'group' => $this->group(),
                'kind' => $this->kind(),
                'route' => '/articles/alpha',
                'routePattern' => $this->routePattern(),
                'navigationRoute' => $this->navigationRoute(),
                'canOpen' => true,
                'canDuplicate' => false,
            ];
        }
    }

    class PublicationSeoSettingsExtension implements PhotonPageSettingsExtension
    {
        public function __construct(
            protected PhotonWorkspaceContext $workspaceContext,
            protected PhotonWorkspaceStore $workspaceStore,
        ) {
        }

        public function key(): string
        {
            return 'seo';
        }

        public function supportsScope(PhotonPageRuntime $page, string $scope): bool
        {
            return $page->key === 'publication:news:single'
                && in_array($scope, ['template', 'record'], true);
        }

        public function resolve(PhotonPageRuntime $page, string $scope): mixed
        {
            $workspace = $this->workspaceContext->current();
            $slug = $scope === 'template'
                ? '__template__'
                : (string) ($page->context['slug'] ?? '');

            return $this->workspaceStore->get(
                $workspace,
                'page-settings:publication-seo:' . $scope . ':news:' . $slug,
            );
        }

        public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void
        {
            if (! is_array($value)) {
                return;
            }

            $workspace = $this->workspaceContext->current();
            $slug = $scope === 'template'
                ? '__template__'
                : (string) ($page->context['slug'] ?? '');

            $this->workspaceStore->put(
                $workspace,
                'page-settings:publication-seo:' . $scope . ':news:' . $slug,
                $value,
            );
        }
    }

    class GenericSeoSettingsExtension implements PhotonPageSettingsExtension
    {
        public function __construct(
            protected PhotonWorkspaceContext $workspaceContext,
            protected PhotonWorkspaceStore $workspaceStore,
        ) {
        }

        public function key(): string
        {
            return 'seo';
        }

        public function supportsScope(PhotonPageRuntime $page, string $scope): bool
        {
            return $page->key === 'home' && $scope === 'page';
        }

        public function resolve(PhotonPageRuntime $page, string $scope): mixed
        {
            return $this->workspaceStore->get(
                $this->workspaceContext->current(),
                $this->workspaceKey($page, $scope),
            );
        }

        public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void
        {
            if (! is_array($value)) {
                return;
            }

            $this->workspaceStore->put(
                $this->workspaceContext->current(),
                $this->workspaceKey($page, $scope),
                $value,
            );
        }

        protected function workspaceKey(PhotonPageRuntime $page, string $scope): string
        {
            return 'page-settings:seo:' . $scope . ':' . md5(
                $page->key . '|' . $page->routePattern . '|' . $page->route,
            );
        }
    }
}

namespace {
    use Illuminate\Http\Request;
    use Init\Photon\Contracts\PhotonAuthorizer;
    use Init\Photon\Contracts\PhotonMutationAccess;
    use Init\Photon\Data\PhotonDocumentData;
    use Init\Photon\Pages\Registry\PhotonPageRegistry;
    use Init\Photon\Pages\Registry\PhotonPageSettingsExtensionRegistry;
    use Init\Photon\Pages\Services\PhotonPageManager;
    use Init\Photon\Storage\PhotonDocumentStore;
    use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
    use Init\Photon\Workspace\Exceptions\PhotonWorkspaceReadonlyException;
    use Init\Photon\Workspace\PhotonWorkspace;
    use Init\Photon\Profiles\Services\WebsiteProfileManager;
    use Tests\Doubles\Photon\StubWebsiteProfileManager;
    use Tests\Doubles\Photon\PublicationArticlePageDefinition;
    use Tests\Doubles\Photon\GenericSeoSettingsExtension;
    use Tests\Doubles\Photon\PublicationSeoSettingsExtension;

    beforeEach(function (): void {
        config()->set('photon.manage_middleware', []);

        app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return true;
            }
        });
        app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                return json_encode([
                    'type' => 'TestActor',
                    'id' => 'profile-editor',
                    'label' => 'Profile Editor',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        });

        app()->singleton(StubWebsiteProfileManager::class, fn () => new StubWebsiteProfileManager());
        app()->singleton(WebsiteProfileManager::class, fn () => app(StubWebsiteProfileManager::class));
        StubWebsiteProfileManager::$profiles = [];
        StubWebsiteProfileManager::$projection = [];

        app(StubWebsiteProfileManager::class)->seed('profile-1', [
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'branches' => [
                'main' => [
                    'name' => 'main',
                    'head_revision_id' => 'rev-1',
                    'is_locked' => false,
                ],
                'draft' => [
                    'name' => 'draft',
                    'head_revision_id' => 'rev-2',
                    'is_locked' => false,
                ],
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
                                            'updatedAt' => '2026-04-11T00:00:00.000Z',
                                            'blocks' => [
                                                ['id' => 'hero-original', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Original']],
                                            ],
                                        ],
                                    ],
                                ],
                                'seo' => [
                                    'page' => ['title' => 'Main Home SEO'],
                                ],
                            ],
                            'publication:news:single' => [
                                'document' => [
                                    'locales' => [
                                        'en' => [
                                            'id' => 'publication-news-single',
                                            'name' => 'News Article',
                                            'route' => '/articles/{slug}',
                                            'updatedAt' => '2026-04-11T00:10:00.000Z',
                                            'blocks' => [
                                                ['id' => 'article-main', 'module' => 'publication-demo', 'type' => 'article', 'props' => ['headline' => 'Main branch article']],
                                            ],
                                        ],
                                    ],
                                ],
                                'resources' => [
                                    'publication:alpha' => [
                                        'heroImage' => 'main-hero.jpg',
                                    ],
                                ],
                                'seo' => [
                                    'template' => [
                                        '__template__' => ['title' => 'Main Template SEO'],
                                    ],
                                    'record' => [
                                        'alpha' => ['title' => 'Main Record SEO'],
                                    ],
                                ],
                            ],
                        ],
                        'site' => [
                            'regions' => [],
                            'settings' => [
                                'design' => ['accentColor' => '#14b8a6'],
                            ],
                        ],
                        'seo' => [],
                        'settings' => [],
                        'meta' => [],
                    ],
                ],
                'rev-2' => [
                    'id' => 'rev-2',
                    'branch' => 'draft',
                    'snapshot' => [
                        'pages' => [
                            'home' => [
                                'document' => [
                                    'locales' => [
                                        'en' => [
                                            'id' => 'home',
                                            'name' => 'Home',
                                            'route' => '/',
                                            'updatedAt' => '2026-04-11T00:30:00.000Z',
                                            'blocks' => [
                                                ['id' => 'hero-draft', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Draft Home']],
                                            ],
                                        ],
                                    ],
                                ],
                                'seo' => [
                                    'page' => ['title' => 'Draft Home SEO'],
                                ],
                            ],
                            'publication:news:single' => [
                                'document' => [
                                    'locales' => [
                                        'en' => [
                                            'id' => 'publication-news-single',
                                            'name' => 'News Article',
                                            'route' => '/articles/{slug}',
                                            'updatedAt' => '2026-04-11T00:40:00.000Z',
                                            'blocks' => [
                                                ['id' => 'article-draft', 'module' => 'publication-demo', 'type' => 'article', 'props' => ['headline' => 'Draft branch article']],
                                            ],
                                        ],
                                    ],
                                ],
                                'resources' => [
                                    'publication:alpha' => [
                                        'heroImage' => 'draft-hero.jpg',
                                    ],
                                ],
                                'seo' => [
                                    'template' => [
                                        '__template__' => ['title' => 'Draft Template SEO'],
                                    ],
                                    'record' => [
                                        'alpha' => ['title' => 'Draft Record SEO'],
                                    ],
                                ],
                            ],
                        ],
                        'site' => [
                            'regions' => [],
                            'settings' => [
                                'design' => ['accentColor' => '#f97316'],
                            ],
                        ],
                        'seo' => [],
                        'settings' => [],
                        'meta' => [],
                    ],
                ],
            ],
        ]);
    });

    function registerPublicationWorkspaceDoubles(): void
    {
        app(PhotonPageRegistry::class)->register(
            app()->make(PublicationArticlePageDefinition::class),
        );
        app(PhotonPageSettingsExtensionRegistry::class)->register(
            app()->make(PublicationSeoSettingsExtension::class),
        );
    }

    function registerGenericSeoWorkspaceDouble(): void
    {
        app(PhotonPageSettingsExtensionRegistry::class)->register(
            app()->make(GenericSeoSettingsExtension::class),
        );
    }

    it('resolves pages from the profile snapshot and returns profile workspace metadata', function (): void {
        $response = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'main',
            ],
        ]));

        $response->assertOk()
            ->assertJsonPath('workspace.profileId', 'profile-1')
            ->assertJsonPath('workspace.revisionId', null)
            ->assertJsonPath('workspace.headRevisionId', 'rev-1')
            ->assertJsonPath('capabilities.canEdit', true)
            ->assertJsonPath('document.blocks.0.props.title', 'Original');
    });

    it('commits profile page saves through the versioning bridge', function (): void {
        $manager = app(PhotonPageManager::class);
        $workspace = new PhotonWorkspace(profileId: 'profile-1', branch: 'main');

        $saved = $manager->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home',
                'name' => 'Home',
                'route' => '/',
                'updatedAt' => '2026-04-11T01:00:00.000Z',
                'blocks' => [
                    ['id' => 'hero-updated', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Updated']],
                ],
            ]),
            resources: [],
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            site: ['settings' => ['design' => ['accentColor' => '#ff5500']]],
            path: '/',
            workspace: $workspace,
            expectedHeadRevisionId: 'rev-1',
            actor: ['id' => 'user-1'],
        );

        expect($saved['revision']['id'])->toBe('rev-3')
            ->and($saved['workspace']['revisionId'])->toBeNull()
            ->and($saved['workspace']['headRevisionId'])->toBe('rev-3')
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'main'),
            )['snapshot']['site']['settings']['design']['accentColor'])->toBe('#ff5500');

        $storedDocument = app(StubWebsiteProfileManager::class)->resolveWorkspace(
            new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'main'),
        )['snapshot']['pages']['home']['document'];
        $projectedDocument = app(\Init\Photon\Support\PhotonLocalizedDocument::class)
            ->projectDocument($storedDocument, 'en', 'en');

        expect($projectedDocument['blocks'][0]['props']['title'])->toBe('Updated');
    });

    it('requires expectedHeadRevisionId for profile workspace save requests', function (): void {
        $this->putJson('/api/photon/v1/pages/home', [
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'main',
            ],
            'path' => '/',
            'document' => [
                'id' => 'home',
                'name' => 'Home',
                'route' => '/',
                'updatedAt' => '2026-04-11T03:00:00.000Z',
                'blocks' => [],
            ],
        ])->assertStatus(422);
    });

    it('returns a conflict response for stale profile workspace save requests', function (): void {
        $this->putJson('/api/photon/v1/pages/home', [
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'main',
            ],
            'expectedHeadRevisionId' => 'stale-rev',
            'path' => '/',
            'document' => [
                'id' => 'home',
                'name' => 'Home',
                'route' => '/',
                'updatedAt' => '2026-04-11T03:00:00.000Z',
                'blocks' => [],
            ],
            'resources' => [],
            'pageSettings' => ['page' => ['name' => 'Home', 'path' => '/']],
            'site' => [],
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'photon_workspace_head_mismatch')
            ->assertJsonPath('expectedHeadRevisionId', 'stale-rev')
            ->assertJsonPath('currentHeadRevisionId', 'rev-1');
    });

    it('rejects stale profile saves when the expected head revision is outdated', function (): void {
        $manager = app(PhotonPageManager::class);

        expect(fn () => $manager->savePage(
            'home',
            app(PhotonDocumentStore::class)->find('home', workspace: new PhotonWorkspace('profile-1', 'main')),
            resources: [],
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            site: [],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-1', branch: 'main'),
            expectedHeadRevisionId: 'stale-rev',
        ))->toThrow(PhotonWorkspaceHeadMismatchException::class);
    });

    it('rejects writes to readonly profile revisions', function (): void {
        $manager = app(PhotonPageManager::class);

        expect(fn () => $manager->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home',
                'name' => 'Home',
                'route' => '/',
                'updatedAt' => '2026-04-11T02:00:00.000Z',
                'blocks' => [],
            ]),
            resources: [],
            pageSettings: ['page' => ['name' => 'Home', 'path' => '/']],
            site: [],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-1', branch: 'main', revisionId: 'rev-1', readonly: true),
            expectedHeadRevisionId: 'rev-1',
        ))->toThrow(PhotonWorkspaceReadonlyException::class);
    });

    it('projects public requests onto the active profile workspace when no workspace is provided', function (): void {
        $response = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
        ]));

        $response->assertOk()
            ->assertJsonPath('workspace.profileId', 'profile-1')
            ->assertJsonPath('workspace.branch', 'main')
            ->assertJsonPath('workspace.revisionId', null)
            ->assertJsonPath('workspace.headRevisionId', 'rev-1')
            ->assertJsonPath('document.blocks.0.props.title', 'Original');
    });

    it('ignores explicit draft workspace overrides for guest requests', function (): void {
        app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return false;
            }
        });

        $response = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'draft',
            ],
        ]));

        $response->assertOk()
            ->assertJsonPath('workspace.profileId', 'profile-1')
            ->assertJsonPath('workspace.branch', 'main')
            ->assertJsonPath('workspace.revisionId', null)
            ->assertJsonPath('workspace.headRevisionId', 'rev-1')
            ->assertJsonPath('document.blocks.0.props.title', 'Original');
    });

    it('allows explicit draft workspace overrides only for manage-capable requests', function (): void {
        app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return $request->headers->get('X-Manage-Photon') === '1';
            }
        });

        $guest = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'draft',
            ],
        ]));

        $managed = $this->withHeaders([
            'X-Manage-Photon' => '1',
        ])->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'draft',
            ],
        ]));

        $guest->assertOk()
            ->assertJsonPath('workspace.branch', 'main')
            ->assertJsonPath('document.blocks.0.props.title', 'Original');

        $managed->assertOk()
            ->assertJsonPath('workspace.branch', 'draft')
            ->assertJsonPath('workspace.revisionId', null)
            ->assertJsonPath('workspace.headRevisionId', 'rev-2')
            ->assertJsonPath('document.blocks.0.props.title', 'Draft Home');
    });

    it('resolves and persists generic seo page settings per branch', function (): void {
        registerGenericSeoWorkspaceDouble();

        $main = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'main',
            ],
        ]));

        $draft = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'draft',
            ],
        ]));

        $main->assertOk()
            ->assertJsonPath('pageSettings.page.seo.title', 'Main Home SEO');
        $draft->assertOk()
            ->assertJsonPath('pageSettings.page.seo.title', 'Draft Home SEO');

        $saved = app(PhotonPageManager::class)->savePage(
            'home',
            PhotonDocumentData::createFromPayload([
                'id' => 'home',
                'name' => 'Home',
                'route' => '/',
                'updatedAt' => '2026-04-11T06:00:00.000Z',
                'blocks' => [
                    ['id' => 'hero-draft-save', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Draft Home']],
                ],
            ]),
            resources: [],
            pageSettings: [
                'page' => [
                    'name' => 'Home',
                    'path' => '/',
                    'seo' => ['title' => 'Draft SEO change'],
                ],
            ],
            site: [],
            path: '/',
            workspace: new PhotonWorkspace(profileId: 'profile-1', branch: 'draft'),
            expectedHeadRevisionId: 'rev-2',
            actor: ['id' => 'user-3'],
        );

        expect($saved['revision']['changeSummary']['paths'])->toContain(
            'pages/home/seo',
        )->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
            new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'draft'),
        )['snapshot']['pages']['home']['seo']['page']['title'])->toBe('Draft SEO change')
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'main'),
            )['snapshot']['pages']['home']['seo']['page']['title'])->toBe('Main Home SEO');
    });

    it('resolves publication template, record SEO, and resources per branch', function (): void {
        registerPublicationWorkspaceDoubles();

        $main = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/articles/alpha',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'main',
            ],
        ]));

        $draft = $this->getJson('/api/photon/v1/pages/resolve?' . http_build_query([
            'path' => '/articles/alpha',
            'workspace' => [
                'profileId' => 'profile-1',
                'branch' => 'draft',
            ],
        ]));

        $main->assertOk()
            ->assertJsonPath('document.blocks.0.props.headline', 'Main branch article')
            ->assertJsonPath('resources.heroImage', 'main-hero.jpg')
            ->assertJsonPath('pageSettings.template.seo.title', 'Main Template SEO')
            ->assertJsonPath('pageSettings.record.seo.title', 'Main Record SEO')
            ->assertJsonPath('site.settings.design.accentColor', '#14b8a6');

        $draft->assertOk()
            ->assertJsonPath('workspace.branch', 'draft')
            ->assertJsonPath('document.blocks.0.props.headline', 'Draft branch article')
            ->assertJsonPath('resources.heroImage', 'draft-hero.jpg')
            ->assertJsonPath('pageSettings.template.seo.title', 'Draft Template SEO')
            ->assertJsonPath('pageSettings.record.seo.title', 'Draft Record SEO')
            ->assertJsonPath('site.settings.design.accentColor', '#f97316');
    });

    it('keeps publication workspace edits isolated per branch head so merge conflicts remain path-based', function (): void {
        registerPublicationWorkspaceDoubles();

        $manager = app(PhotonPageManager::class);
        $workspace = new PhotonWorkspace(profileId: 'profile-1', branch: 'draft');

        $saved = $manager->savePage(
            'publication:news:single',
            PhotonDocumentData::createFromPayload([
                'id' => 'publication-news-single',
                'name' => 'News Article',
                'route' => '/articles/{slug}',
                'updatedAt' => '2026-04-11T05:00:00.000Z',
                'blocks' => [
                    ['id' => 'article-merge', 'module' => 'publication-demo', 'type' => 'article', 'props' => ['headline' => 'Draft merge candidate']],
                ],
            ]),
            resources: ['heroImage' => 'draft-conflict.jpg'],
            pageSettings: [
                'template' => [
                    'seo' => ['title' => 'Draft template change'],
                ],
                'record' => [
                    'seo' => ['title' => 'Draft record change'],
                ],
            ],
            site: ['settings' => ['design' => ['accentColor' => '#0f172a']]],
            path: '/articles/alpha',
            workspace: $workspace,
            expectedHeadRevisionId: 'rev-2',
            actor: ['id' => 'user-2'],
        );

        expect($saved['revision']['id'])->toBe('rev-3')
            ->and($saved['revision']['changeSummary']['paths'])->toBe([
                'pages/publication:news:single/document',
                'pages/publication:news:single/resources',
                'pages/publication:news:single/settings',
                'pages/publication:news:single/seo',
                'site',
            ])
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'draft'),
            )['snapshot']['pages']['publication:news:single']['resources']['publication:alpha']['heroImage'])->toBe('draft-conflict.jpg')
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'draft'),
            )['snapshot']['pages']['publication:news:single']['seo']['record']['alpha']['title'])->toBe('Draft record change')
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'main'),
            )['snapshot']['pages']['publication:news:single']['resources']['publication:alpha']['heroImage'])->toBe('main-hero.jpg')
            ->and(app(StubWebsiteProfileManager::class)->resolveWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace('profile-1', 'main'),
            )['snapshot']['pages']['publication:news:single']['seo']['record']['alpha']['title'])->toBe('Main Record SEO');
    });
}
