<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotUnavailable;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;

beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode([
                'type' => 'TestActor',
                'id' => 'editor-7',
                'label' => 'Casey Reviewer',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    });

    Config::set('photon.manage_middleware', []);
    Config::set('spatie-medialibrary-temporary-uploads.middleware', []);
    Config::set('spatie-medialibrary-temporary-uploads.disk', 'temporary-uploads');
    Config::set('filesystems.disks.temporary-uploads', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/temporary-uploads'),
        'url' => 'https://example.test/temporary-uploads',
    ]);
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('filesystems.disks.blob-archive', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-archive'),
        'url' => 'https://example.test/blob-archive',
    ]);
    Config::set('spatie-medialibrary-temporary-uploads.allowed_mimetypes', [
        'application/json',
        'application/octet-stream',
        'text/plain',
    ]);
    Config::set('photon.versioned_state.files.driver', 'local');
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Config::set('photon.versioned_state.partitions.archive_storage.disk', 'blob-archive');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', 'cold-storage');

    Storage::fake('temporary-uploads');
    Storage::fake('blob-permanent');
    Storage::fake('blob-archive');

    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return $request->user() !== null;
        }
    });
});

function pageDocument(string $id, string $name, string $route, array $blocks = []): array
{
    return [
        'id' => $id,
        'name' => $name,
        'route' => $route,
        'updatedAt' => '2026-05-16T12:00:00.000Z',
        'blocks' => $blocks,
    ];
}

function fakeSnapshotUpload(array $blocks): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'photon-ydoc-');

    if ($path === false) {
        throw new RuntimeException('Failed to allocate a CRDT snapshot fixture.');
    }

    file_put_contents($path, app(YDocSnapshotter::class)->encodeBlocks($blocks));

    return new UploadedFile(
        $path,
        'document-body.json',
        'application/json',
        null,
        true,
    );
}

function uploadSnapshot(array $blocks, string $documentId = 'photon-snapshot-page'): string
{
    $response = test()->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakeSnapshotUpload($blocks),
        'context' => 'photon',
        'metadata' => [
            'documentId' => $documentId,
        ],
    ])->assertCreated();

    return (string) $response->json('upload.id');
}

function snapshotKey(string $snapshotUrl): string
{
    $needle = 'crdt-snapshots/';
    $position = strpos($snapshotUrl, $needle);

    expect($position)->not->toBeFalse();

    return substr($snapshotUrl, $position);
}

it('persists document body events as blob references and materializes them through the create and save surfaces', function (): void {
    $firstUploadId = uploadSnapshot([
        [
            'id' => 'hero',
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => 'Snapshot v1'],
        ],
    ], 'photon-snapshot-page');

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Snapshot page',
        'route' => '/snapshot-page',
        'document' => pageDocument('photon-snapshot-page', 'Snapshot page', '/snapshot-page'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => $firstUploadId,
        ],
    ])->assertCreated();

    $created->assertJsonPath('document.blocks.0.props.title', 'Snapshot v1');

    $view = DocumentView::query()->where('page_key', 'page:snapshot-page')->firstOrFail();
    $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);
    $snapshot = $bodyView->locale_snapshots['en'] ?? null;

    expect($snapshot)->toBeArray()
        ->and($snapshot['snapshot_url'] ?? null)->toBeString()
        ->and($snapshot['size_bytes'] ?? 0)->toBeGreaterThan(0)
        ->and($snapshot['checksum'] ?? null)->toBeString();

    $bodyEventRow = DB::table(EventStore::TABLE)
        ->where('aggregate_type', 'document_body')
        ->where('aggregate_id', $view->body_aggregate_id)
        ->orderByDesc('append_order')
        ->firstOrFail();

    $payload = json_decode((string) $bodyEventRow->payload, true, flags: JSON_THROW_ON_ERROR);
    $metadata = json_decode((string) $bodyEventRow->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($payload))->toBe(['snapshot_url', 'size_bytes', 'checksum'])
        ->and($payload)->not->toHaveKey('locale')
        ->and($payload)->not->toHaveKey('yjsUpdateBlob')
        ->and($metadata['body_locale'] ?? null)->toBe('en');

    $finalizeRow = DB::table(EventStore::TABLE)
        ->where('aggregate_type', 'document_body_snapshot')
        ->where('aggregate_id', sprintf('%s:%s', (string) $view->id, (string) $bodyEventRow->event_id))
        ->orderByDesc('append_order')
        ->first();

    expect($finalizeRow)->not->toBeNull();

    $secondUploadId = uploadSnapshot([
        [
            'id' => 'hero',
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => 'Snapshot v2'],
        ],
    ], 'photon-snapshot-page');

    $saved = $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:snapshot-page'), [
        'path' => '/snapshot-page',
        'expectedAggregateVersion' => (int) $view->aggregate_version,
        'document' => [
            ...$created->json('document'),
            'updatedAt' => '2026-05-16T12:30:00.000Z',
        ],
        'pageSettings' => [
            'page' => [
                'name' => 'Snapshot page',
                'path' => '/snapshot-page',
            ],
        ],
        'site' => ['regions' => []],
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => $secondUploadId,
        ],
    ])->assertOk();

    $saved->assertJsonPath('document.blocks.0.props.title', 'Snapshot v2');
});

it('does not let metadata saves overwrite a newer body snapshot', function (): void {
    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Split aggregate page',
        'route' => '/split-aggregate-page',
        'document' => pageDocument('photon-split-aggregate-page', 'Split aggregate page', '/split-aggregate-page'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Body v1'],
                ],
            ], 'photon-split-aggregate-page'),
        ],
    ])->assertCreated();

    $view = DocumentView::query()->where('page_key', 'page:split-aggregate-page')->firstOrFail();

    $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:split-aggregate-page'), [
        'path' => '/split-aggregate-page',
        'expectedAggregateVersion' => (int) $view->aggregate_version,
        'document' => [
            ...$created->json('document'),
            'updatedAt' => '2026-05-16T12:10:00.000Z',
        ],
        'pageSettings' => [
            'page' => [
                'name' => 'Split aggregate page',
                'path' => '/split-aggregate-page',
            ],
        ],
        'site' => ['regions' => []],
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Body v2'],
                ],
            ], 'photon-split-aggregate-page'),
        ],
    ])->assertOk()
        ->assertJsonPath('document.blocks.0.props.title', 'Body v2');

    $latestView = DocumentView::query()->where('page_key', 'page:split-aggregate-page')->firstOrFail();

    $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:split-aggregate-page'), [
        'path' => '/split-aggregate-page',
        'expectedAggregateVersion' => (int) $latestView->aggregate_version,
        'document' => pageDocument(
            'photon-split-aggregate-page',
            'Split aggregate page renamed',
            '/split-aggregate-page',
            [
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Body v1 stale'],
                ],
            ],
        ),
        'pageSettings' => [
            'page' => [
                'name' => 'Split aggregate page renamed',
                'path' => '/split-aggregate-page',
            ],
        ],
        'site' => ['regions' => []],
    ])->assertOk()
        ->assertJsonPath('document.name', 'Split aggregate page renamed')
        ->assertJsonPath('document.blocks.0.props.title', 'Body v2');
});

it('falls back by locale and fails closed when an active snapshot disappears', function (): void {
    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Localized content demo',
        'route' => '/localized-content-demo',
        'document' => pageDocument('photon-localized-content-demo', 'Localized content demo', '/localized-content-demo'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'English body'],
                ],
            ], 'photon-localized-content-demo'),
        ],
    ])->assertCreated();

    $view = DocumentView::query()->where('page_key', 'page:localized-content-demo')->firstOrFail();

    $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:localized-content-demo'), [
        'path' => '/localized-content-demo',
        'expectedAggregateVersion' => (int) $view->aggregate_version,
        'document' => pageDocument('photon-localized-content-demo', 'Localized content demo', '/localized-content-demo'),
        'pageSettings' => [
            'page' => [
                'name' => 'Localized content demo',
                'path' => '/localized-content-demo',
            ],
        ],
        'site' => ['regions' => []],
        'bodySnapshot' => [
            'locale' => 'kk',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Kazakh body'],
                ],
            ], 'photon-localized-content-demo'),
        ],
    ])->assertOk();

    $repository = app(EventSourcedStaticPageRepository::class);

    expect($repository->findByPageKey('page:localized-content-demo', 'kk')?->blocks[0]?->props['title'] ?? null)
        ->toBe('Kazakh body')
        ->and($repository->findByPageKey('page:localized-content-demo', 'fr')?->blocks[0]?->props['title'] ?? null)
        ->toBe('English body');

    $bodyView = DocumentBodyView::query()->findOrFail($view->body_aggregate_id);
    $englishSnapshotUrl = (string) ($bodyView->locale_snapshots['en']['snapshot_url'] ?? '');

    Storage::disk('blob-permanent')->delete(snapshotKey($englishSnapshotUrl));

    expect(fn () => $repository->findByPageKey('page:localized-content-demo', 'en'))
        ->toThrow(DocumentBodySnapshotUnavailable::class);

    $this->getJson('/api/photon/v1/pages/resolve?path=%2Flocalized-content-demo')
        ->assertStatus(503)
        ->assertJsonPath('code', 'document_body_snapshot_unavailable');
});

it('rejects event-sourced static page creation with inline blocks when no staged body snapshot is provided', function (): void {
    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Inline fallback should fail',
        'route' => '/inline-fallback-should-fail',
        'document' => pageDocument(
            'photon-inline-fallback',
            'Inline fallback should fail',
            '/inline-fallback-should-fail',
            [
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Inline blocks are no longer accepted'],
                ],
            ],
        ),
    ])->assertStatus(422);
});

it('rejects staged document body uploads that were created for a different source document', function (): void {
    $uploadId = uploadSnapshot([
        [
            'id' => 'hero',
            'module' => 'marketing-demo',
            'type' => 'hero-spotlight',
            'props' => ['title' => 'Wrong document id'],
        ],
    ], 'photon-other-document');

    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Mismatched snapshot',
        'route' => '/mismatched-snapshot',
        'document' => pageDocument('photon-mismatched-snapshot', 'Mismatched snapshot', '/mismatched-snapshot'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => $uploadId,
        ],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'document_body_snapshot_rejected');
});

it('includes metadata baselines and collaboration sessions for manage-capable event-sourced pages', function (): void {
    $this->actingAs(new GenericUser([
        'id' => 'editor-42',
        'name' => 'Jordan Editor',
        'email' => 'jordan@example.test',
    ]));

    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Collaborative page',
        'route' => '/collaborative-page',
        'document' => pageDocument('photon-collaborative-page', 'Collaborative page', '/collaborative-page'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Presence title'],
                ],
            ], 'photon-collaborative-page'),
        ],
    ])->assertCreated();

    $created
        ->assertJsonPath('metadataBaseline.documentId', fn (string $value): bool => $value !== '')
        ->assertJsonPath('metadataBaseline.expectedAggregateVersion', 2)
        ->assertJsonPath('collaboration.provider.kind', 'broadcast-channel')
        ->assertJsonPath('collaboration.provider.rejoinPolicy', 'session-authoritative-lww')
        ->assertJsonPath('collaboration.body.countedEventAggregate', 'document_body')
        ->assertJsonPath('collaboration.presence.self.id', 'editor-42')
        ->assertJsonPath('collaboration.presence.offlineAfterMs', 15000)
        ->assertJsonPath(
            'collaboration.presenceEndpoint',
            '/api/photon/v1/pages/page%3Acollaborative-page/presence',
        );

    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path=%2Fcollaborative-page')
        ->assertOk();

    $resolved
        ->assertJsonPath('metadataBaseline.expectedAggregateVersion', 2)
        ->assertJsonPath('collaboration.presence.self.label', 'Jordan Editor');
});

it('allows body-only saves without requiring a metadata baseline write', function (): void {
    $created = $this->postJson('/api/photon/v1/pages', [
        'name' => 'Body only page',
        'route' => '/body-only-page',
        'document' => pageDocument('photon-body-only-page', 'Body only page', '/body-only-page'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Body only v1'],
                ],
            ], 'photon-body-only-page'),
        ],
    ])->assertCreated();

    $saved = $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:body-only-page'), [
        'path' => '/body-only-page',
        'document' => [
            ...$created->json('document'),
            'updatedAt' => '2026-05-16T13:00:00.000Z',
        ],
        'pageSettings' => [
            'page' => [
                'name' => 'Body only page',
                'path' => '/body-only-page',
            ],
        ],
        'site' => ['regions' => []],
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Body only v2'],
                ],
            ], 'photon-body-only-page'),
        ],
    ])->assertOk();

    $saved->assertJsonPath('document.blocks.0.props.title', 'Body only v2');

    $view = DocumentView::query()->where('page_key', 'page:body-only-page')->firstOrFail();

    expect((int) $view->aggregate_version)->toBe(2);
});

it('deduplicates identical converged body snapshots into one counted document_body event', function (): void {
    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Deduped page',
        'route' => '/deduped-page',
        'document' => pageDocument('photon-deduped-page', 'Deduped page', '/deduped-page'),
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Stable body'],
                ],
            ], 'photon-deduped-page'),
        ],
    ])->assertCreated();

    $this->putJson('/api/photon/v1/pages/'.rawurlencode('page:deduped-page'), [
        'path' => '/deduped-page',
        'document' => pageDocument('photon-deduped-page', 'Deduped page', '/deduped-page'),
        'pageSettings' => [
            'page' => [
                'name' => 'Deduped page',
                'path' => '/deduped-page',
            ],
        ],
        'site' => ['regions' => []],
        'bodySnapshot' => [
            'locale' => 'en',
            'temporaryUploadId' => uploadSnapshot([
                [
                    'id' => 'hero',
                    'module' => 'marketing-demo',
                    'type' => 'hero-spotlight',
                    'props' => ['title' => 'Stable body'],
                ],
            ], 'photon-deduped-page'),
        ],
    ])->assertOk();

    $view = DocumentView::query()->where('page_key', 'page:deduped-page')->firstOrFail();

    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_type', 'document_body')
        ->where('aggregate_id', $view->body_aggregate_id)
        ->count())->toBe(1);
});
