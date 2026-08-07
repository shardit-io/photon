<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Init\Photon\Commands\BackfillDocumentBodyBlobReferencesCommand;
use Init\Photon\Commands\MigratePhotonLocalizedDocumentsCommand;
use Init\Photon\Commands\ReconcileProfileBodyCommand;
use Init\Photon\Contracts\PhotonDocumentDefinition;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Commands\AppendDocumentBody;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\ResolveDocumentDraftConflict;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Commands\UpdateDocumentMetadata;
use Init\Photon\Pages\Crdt\DocumentBodyWriter;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentDraftDiscarded;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Events\DocumentLivePromoted;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\Pages\Events\DocumentPublished;
use Init\Photon\Pages\Events\DocumentStateRestored;
use Init\Photon\Pages\Handlers\AppendDocumentBodyHandler;
use Init\Photon\Pages\Handlers\CreateDocumentHandler;
use Init\Photon\Pages\Handlers\DiscardDocumentDraftHandler;
use Init\Photon\Pages\Handlers\PublishDocumentHandler;
use Init\Photon\Pages\Handlers\ResolveDocumentDraftConflictHandler;
use Init\Photon\Pages\Handlers\SaveDocumentDraftHandler;
use Init\Photon\Pages\Handlers\UpdateDocumentMetadataHandler;
use Init\Photon\Pages\Projectors\DocumentProjector;
use Init\Photon\Pages\Registry\PhotonPageRegistry;
use Init\Photon\Pages\Registry\PhotonPageRuntimeDataRegistry;
use Init\Photon\Pages\Registry\PhotonPageSettingsExtensionRegistry;
use Init\Photon\Pages\Releases\DocumentMergeSurfaceProvider;
use Init\Photon\Pages\Releases\DocumentReleasePreviewDriver;
use Init\Photon\Pages\Releases\DocumentReleasePublishDriver;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\DocumentBodyBackfillProjectionRepairCoordinator;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Support\SynchronizedDocumentBodyBackfillProjectionRepairCoordinator;
use Init\Photon\Pages\Upcasters\DocumentBodyAppliedV1ToV2Upcaster;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\Registry\PhotonDocumentRegistry;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Init\Photon\Site\Frame\FooterPhotonSiteFrameRegion;
use Init\Photon\Site\Frame\HeaderPhotonSiteFrameRegion;
use Init\Photon\Site\Registry\PhotonSiteFrameRegionRegistry;
use Init\Photon\Site\Registry\PhotonSiteSettingsExtensionRegistry;
use Init\Photon\Site\Services\PhotonSiteManager;
use Init\Photon\Site\Settings\ComponentLibraryPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\DesignPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\InteractionsPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\InteractionSurfacesPhotonSiteSettingsExtension;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Support\PhotonLocalizationManifest;
use Init\Photon\Support\PhotonLocalizedDocument;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\UpcasterRegistry;
use Init\Photon\Workspace\PhotonRequestWorkspaceResolver;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceResolver;
use Init\Photon\Workspace\PhotonWorkspaceStore;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;
use Init\Settings\Models\SettingsView;
use Init\Settings\Projectors\SettingsProjector;
use LogicException;

/**
 * Bindings and bootstrap for the Pages / Documents bounded context:
 * Document + DocumentBody aggregates, DocumentProjector, page and
 * document registries, workspace services, site-frame regions and
 * site-settings extensions.
 */
class PagesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->commands([
            MigratePhotonLocalizedDocumentsCommand::class,
            BackfillDocumentBodyBlobReferencesCommand::class,
            ReconcileProfileBodyCommand::class,
        ]);

        $this->app->singleton(PhotonIntegrationRegistry::class, fn () => new PhotonIntegrationRegistry);
        $this->app->singleton(PhotonDocumentRegistry::class, fn () => new PhotonDocumentRegistry);
        $this->app->singleton(PhotonPageRegistry::class, fn () => new PhotonPageRegistry);
        $this->app->singleton(PhotonPageRuntimeDataRegistry::class, fn () => new PhotonPageRuntimeDataRegistry);
        $this->app->singleton(PhotonPageSettingsExtensionRegistry::class, fn () => new PhotonPageSettingsExtensionRegistry);
        $this->app->singleton(YDocSnapshotter::class);
        $this->app->singleton(YDocBlobStore::class);
        $this->app->singleton(DocumentBodyWriter::class);
        $this->app->singleton(EventSourcedStaticPageRepository::class);
        $this->app->singleton(
            DocumentBodyBackfillProjectionRepairCoordinator::class,
            SynchronizedDocumentBodyBackfillProjectionRepairCoordinator::class,
        );
        $this->app->singleton(PhotonSiteFrameRegionRegistry::class, fn () => new PhotonSiteFrameRegionRegistry);
        $this->app->singleton(PhotonSiteSettingsExtensionRegistry::class, fn () => new PhotonSiteSettingsExtensionRegistry);
        $this->app->singleton(PhotonWorkspaceContext::class);
        $this->app->singleton(PhotonWorkspaceResolver::class);
        $this->app->singleton(PhotonRequestWorkspaceResolver::class);
        $this->app->singleton(PhotonWorkspaceVersioningBridge::class);
        $this->app->singleton(PhotonWorkspaceStore::class);
        $this->app->singleton(PhotonLocalizationManifest::class);
        $this->app->singleton(PhotonLocalizedDocument::class);
        $this->app->singleton(PhotonDocumentStore::class);
        $this->app->singleton(PhotonSiteManager::class);
        $this->app->singleton(PhotonPageManager::class);
        $this->app->singleton(PhotonPageReadYourWritesTargetResolver::class);

        $this->app->singleton(DocumentProjector::class, function ($app) {
            return new DocumentProjector(
                $app->make(ProjectorContext::class),
            );
        });
    }

    public function boot(): void
    {
        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(DocumentCreated::class);
        $eventTypes->register(DocumentMetadataUpdated::class);
        $eventTypes->register(DocumentBodyProvisioned::class);
        $eventTypes->register(DocumentBodyLinked::class);
        $eventTypes->register(DocumentBodyRebound::class);
        $eventTypes->register(DocumentBodyApplied::class);
        $eventTypes->register(DocumentDraftSaved::class);
        $eventTypes->register(DocumentPublished::class);
        $eventTypes->register(DocumentDraftDiscarded::class);
        $eventTypes->register(DocumentLivePromoted::class);
        $eventTypes->register(DocumentStateRestored::class);

        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(DocumentProjector::class),
        );
        try {
            $this->app->make(AsyncProjectorRegistry::class)->register(
                $this->app->make(DocumentProjector::class),
            );
        } catch (LogicException) {
            // Test boots may re-run provider registration in the same app.
        }

        $aggregateRegistry = $this->app->make(AggregateRegistry::class);
        $aggregateRegistry->register(Document::TYPE, Document::class);
        $aggregateRegistry->register(DocumentBody::TYPE, DocumentBody::class);

        $bus = $this->app->make(CommandBus::class);
        $bus->register(CreateDocument::class, CreateDocumentHandler::class);
        $bus->register(UpdateDocumentMetadata::class, UpdateDocumentMetadataHandler::class);
        $bus->register(AppendDocumentBody::class, AppendDocumentBodyHandler::class);
        // P2 page lifecycle (default workspace, additive): draft -> publish ->
        // discard -> conflict-resolve. Mirrors the Publication command bindings.
        $bus->register(SaveDocumentDraft::class, SaveDocumentDraftHandler::class);
        $bus->register(PublishDocument::class, PublishDocumentHandler::class);
        $bus->register(DiscardDocumentDraft::class, DiscardDocumentDraftHandler::class);
        $bus->register(ResolveDocumentDraftConflict::class, ResolveDocumentDraftConflictHandler::class);

        $this->app->make(UpcasterRegistry::class)->register(
            DocumentBodyApplied::class,
            1,
            new DocumentBodyAppliedV1ToV2Upcaster,
        );

        $this->app->make(ProjectionModelRegistry::class)->register(
            DocumentBody::TYPE,
            DocumentBodyView::class,
        );

        $this->app->make(ProjectionModelRegistry::class)->register(
            Document::TYPE,
            DocumentView::class,
        );

        // Draft-aware projection wiring lets the release framework write the
        // draft_* columns, stage page edits into releases, and publish them.
        // aggregate_version stays the current-version column (no rename).
        $this->app->make(DraftAwareProjectionRegistry::class)->register(
            new DraftAwareProjectionRegistration(
                aggregateType: Document::TYPE,
                projectionClass: DocumentView::class,
                table: 'photon_document_views',
                currentVersionColumn: 'aggregate_version',
                // A1/P4 — staging a page edit into a release materializes a preview
                // (release_payload / release_aggregate_version + a release_contents
                // row) via DocumentReleasePreviewDriver; publishing the release
                // promotes it to live via DocumentReleasePublishDriver
                // (DocumentLivePromoted). Together they make ReleasePublisher accept
                // and publish page documents, which is the GAPS A6 reachability path:
                // a release publish marks an overlapping local page draft stale and
                // the merge surface below resolves it.
                releasePreview: new ReleasePreviewDefinition(
                    aggregateType: Document::TYPE,
                    payloadColumn: 'release_payload',
                    aggregateVersionColumn: 'release_aggregate_version',
                    driverClass: DocumentReleasePreviewDriver::class,
                ),
                releasePublishDriver: DocumentReleasePublishDriver::class,
                // A real field-by-field merge surface so a stale page draft is
                // resolvable (StaleDraftDetector reports requiresManualMerge and
                // ResolveDocumentDraftConflict merges).
                mergeSurfaceProvider: DocumentMergeSurfaceProvider::class,
            ),
        );

        $readBarriers = $this->app->make(ReadBarrierRegistry::class);

        foreach ([
            [PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE, DocumentView::class],
            [PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE, DocumentBodyView::class],
            [PhotonPageReadYourWritesTargetResolver::SITE_SETTINGS_READ_SURFACE, SettingsView::class],
        ] as [$surface, $modelClass]) {
            try {
                $readBarriers->register(new AggregateStateReadBarrier(
                    $this->app->make('db')->connection(),
                    $surface,
                    $modelClass,
                    relevantProjectors: $surface === PhotonPageReadYourWritesTargetResolver::SITE_SETTINGS_READ_SURFACE
                        ? [SettingsProjector::class]
                        : [DocumentProjector::class],
                ));
            } catch (LogicException) {
                // Test boots may re-run provider registration in the same app.
            }
        }

        $documentRegistry = $this->app->make(PhotonDocumentRegistry::class);
        $integrationRegistry = $this->app->make(PhotonIntegrationRegistry::class);
        $siteFrameRegionRegistry = $this->app->make(PhotonSiteFrameRegionRegistry::class);
        $siteSettingsExtensionRegistry = $this->app->make(PhotonSiteSettingsExtensionRegistry::class);

        foreach ((array) config('photon.documents', []) as $key => $document) {
            if (is_string($document) && is_subclass_of($document, PhotonDocumentDefinition::class)) {
                $document = $this->app->make($document);
            }

            $documentRegistry->register((string) $key, $document);
        }

        foreach ((array) config('photon.integrations', []) as $integrationClass) {
            $integrationRegistry->register($this->app->make($integrationClass));
        }

        $siteFrameRegionRegistry->register($this->app->make(HeaderPhotonSiteFrameRegion::class));
        $siteFrameRegionRegistry->register($this->app->make(FooterPhotonSiteFrameRegion::class));
        $siteSettingsExtensionRegistry->register($this->app->make(DesignPhotonSiteSettingsExtension::class));
        $siteSettingsExtensionRegistry->register($this->app->make(InteractionSurfacesPhotonSiteSettingsExtension::class));
        $siteSettingsExtensionRegistry->register($this->app->make(InteractionsPhotonSiteSettingsExtension::class));
        $siteSettingsExtensionRegistry->register($this->app->make(ComponentLibraryPhotonSiteSettingsExtension::class));

        $this->registerPageStudioRoutes();
    }

    /**
     * Page lifecycle studio API (default workspace). Mirrors the Publication
     * RootServiceProvider route group: prefix `api/page-studio/v1`, gated by
     * the same photon manage middleware the page writers use. The Next module
     * declares these endpoints without the leading /api because the transport
     * base URL already includes it.
     */
    private function registerPageStudioRoutes(): void
    {
        if (! (bool) config('photon.page_studio_api.enabled', true)) {
            return;
        }

        $prefix = trim((string) config('photon.page_studio_api.prefix', 'page-studio/v1'), '/');
        $configuredMiddleware = config('photon.page_studio_api.middleware');
        $middleware = $configuredMiddleware === null
            ? array_values(array_unique([
                'api',
                ...((array) config('photon.manage_middleware', ['auth:sanctum'])),
            ]))
            : (array) $configuredMiddleware;

        Route::prefix('api/'.$prefix)
            ->middleware($middleware)
            ->as((string) config('photon.page_studio_api.name_prefix', 'photon.page-studio.'))
            ->group(__DIR__.'/../../routes/page-studio-api.php');
    }
}
