<?php

namespace Init\Publication;

use Illuminate\Support\Facades\Route;
use Init\Comment\Models\Comment;
use Init\Comment\Models\CommentRating;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\BulkOperationCommandHandler;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Aggregates\PublicationTermMembership as PublicationTermMembershipAggregate;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\DeletePublication;
use Init\Publication\Commands\DiscardPublicationDraft;
use Init\Publication\Commands\ImportPublications;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\ReplacePublicationTermMembership;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Commands\RestoreFromRevision;
use Init\Publication\Commands\RestorePublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Commands\SendPublicationNotification;
use Init\Publication\Commands\SyncPublicationTaxonomiesCommand;
use Init\Publication\Database\Seeders\RootSeeder;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftDiscarded;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Events\PublicationStateRestored;
use Init\Publication\Events\PublicationTermMembershipReplaced;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Filament\RootPlugin;
use Init\Publication\Handlers\ArchivePublicationHandler;
use Init\Publication\Handlers\CorrectPublicationEventHandler;
use Init\Publication\Handlers\CreatePublicationHandler;
use Init\Publication\Handlers\DeletePublicationHandler;
use Init\Publication\Handlers\DiscardPublicationDraftHandler;
use Init\Publication\Handlers\PublishPublicationHandler;
use Init\Publication\Handlers\ReplacePublicationTermMembershipHandler;
use Init\Publication\Handlers\ResolvePublicationDraftConflictHandler;
use Init\Publication\Handlers\RestoreFromRevisionHandler;
use Init\Publication\Handlers\RestorePublicationHandler;
use Init\Publication\Handlers\SavePublicationDraftHandler;
use Init\Publication\Handlers\SendPublicationNotificationHandler;
use Init\Publication\Models\Publication;
use Init\Publication\Operations\PublicationOperationInverseResolver;
use Init\Publication\Projectors\PublicationAnalyticsRollupProjector;
use Init\Publication\Projectors\PublicationProjector;
use Init\Publication\Projectors\PublicationSummaryProjector;
use Init\Publication\ReadBarriers\PublicationAnalyticsRollupReadBarrier;
use Init\Publication\Releases\PublicationMergeSurfaceProvider;
use Init\Publication\Releases\PublicationReleasePreviewDriver;
use Init\Publication\Releases\PublicationReleasePublishDriver;
use Init\Publication\Support\PublicationCorrectionCache;
use Init\Reaction\Models\Reaction;
use Init\View\Models\View;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('publication')
            ->hasConfigFile()
            ->hasMigration('create_publications_table')
            ->hasCommand(SyncPublicationTaxonomiesCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(PublicationCorrectionCache::class);

        SeederRegistry::registerIfNotExists('init/publication', [
            RootSeeder::class,
        ]);

        FilamentPluginRegistry::registerPlugin(RootPlugin::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->registerPhotonVersionedStateSurface();

        Publication::resolveRelationUsing('comments', function (Publication $publication) {
            return $publication->morphMany(Comment::class, 'subject');
        });

        Publication::resolveRelationUsing('publishedComments', function (Publication $publication) {
            return $publication->morphMany(Comment::class, 'subject')
                ->publiclyVisible();
        });

        Publication::resolveRelationUsing('commentRating', function (Publication $publication) {
            return $publication->morphOne(CommentRating::class, 'subject');
        });

        Publication::resolveRelationUsing('reactions', function (Publication $publication) {
            return $publication->morphMany(Reaction::class, 'subject');
        });

        Publication::resolveRelationUsing('views', function (Publication $publication) {
            return $publication->morphMany(View::class, 'subject');
        });

        if (config('publication.public_api.enabled')) {
            Route::prefix('api')
                ->middleware(config('publication.public_api.middleware', ['api']))
                ->as(config('publication.public_api.name_prefix', 'publication.api.'))
                ->group(__DIR__.'/../routes/api.php');
        }

        if (config('publication.studio_api.enabled', true)) {
            Route::prefix('api/'.trim((string) config('publication.studio_api.prefix', 'publication-studio/v1'), '/'))
                ->middleware(config('publication.studio_api.middleware', ['api', 'auth:sanctum']))
                ->as(config('publication.studio_api.name_prefix', 'publication.studio.'))
                ->group(__DIR__.'/../routes/studio-api.php');
        }
    }

    private function registerPhotonVersionedStateSurface(): void
    {
        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(PublicationCreated::class);
        $eventTypes->register(PublicationDraftSaved::class);
        $eventTypes->register(PublicationDraftDiscarded::class);
        $eventTypes->register(PublicationLivePromoted::class);
        $eventTypes->register(PublicationPublished::class);
        $eventTypes->register(PublicationArchived::class);
        $eventTypes->register(PublicationRestored::class);
        $eventTypes->register(PublicationDeleted::class);
        $eventTypes->register(PublicationStateRestored::class);
        $eventTypes->register(PublicationCorrected::class);
        $eventTypes->register(PublicationTermMembershipReplaced::class);

        $commandBus = $this->app->make(CommandBus::class);
        $commandBus->register(CreatePublication::class, CreatePublicationHandler::class);
        $commandBus->register(ImportPublications::class, BulkOperationCommandHandler::class);
        $commandBus->register(SavePublicationDraft::class, SavePublicationDraftHandler::class);
        $commandBus->register(DiscardPublicationDraft::class, DiscardPublicationDraftHandler::class);
        $commandBus->register(PublishPublication::class, PublishPublicationHandler::class);
        $commandBus->register(ArchivePublication::class, ArchivePublicationHandler::class);
        $commandBus->register(DeletePublication::class, DeletePublicationHandler::class);
        $commandBus->register(RestorePublication::class, RestorePublicationHandler::class);
        $commandBus->register(RestoreFromRevision::class, RestoreFromRevisionHandler::class);
        $commandBus->register(CorrectPublicationEvent::class, CorrectPublicationEventHandler::class);
        $commandBus->register(ResolvePublicationDraftConflict::class, ResolvePublicationDraftConflictHandler::class);
        $commandBus->register(ReplacePublicationTermMembership::class, ReplacePublicationTermMembershipHandler::class);
        $commandBus->register(SendPublicationNotification::class, SendPublicationNotificationHandler::class);

        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(PublicationProjector::class),
        );
        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(PublicationSummaryProjector::class),
        );
        $this->app->make(AsyncProjectorRegistry::class)->register(
            $this->app->make(PublicationAnalyticsRollupProjector::class),
        );

        $this->app->make(ReadBarrierRegistry::class)->register(
            new AggregateStateReadBarrier(
                $this->app->make('db')->connection(),
                PublicationResource::readYourWritesSurface(),
                Publication::class,
            ),
        );
        $this->app->make(ReadBarrierRegistry::class)->register(
            $this->app->make(PublicationAnalyticsRollupReadBarrier::class),
        );

        $this->app->make(AggregateRegistry::class)->register(
            PublicationAggregate::TYPE,
            PublicationAggregate::class,
        );
        $this->app->make(AggregateRegistry::class)->register(
            PublicationTermMembershipAggregate::TYPE,
            PublicationTermMembershipAggregate::class,
        );

        $this->app->make(DraftAwareProjectionRegistry::class)->register(new DraftAwareProjectionRegistration(
            aggregateType: PublicationAggregate::TYPE,
            projectionClass: Publication::class,
            table: 'publications',
            releasePreview: new ReleasePreviewDefinition(
                aggregateType: PublicationAggregate::TYPE,
                payloadColumn: 'release_payload',
                aggregateVersionColumn: 'release_aggregate_version',
                driverClass: PublicationReleasePreviewDriver::class,
            ),
            releasePublishDriver: PublicationReleasePublishDriver::class,
            mergeSurfaceProvider: PublicationMergeSurfaceProvider::class,
            draftLockOnReleaseConflict: false,
        ));

        $this->app->make(ProjectionModelRegistry::class)->register(
            PublicationAggregate::TYPE,
            Publication::class,
        );

        $this->app->make(OperationInverseRegistry::class)->register(
            $this->app->make(PublicationOperationInverseResolver::class),
        );
    }
}
