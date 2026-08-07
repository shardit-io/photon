<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Init\Photon\Assets\PassthroughPhotonAssetResolver;
use Init\Photon\Authorization\DenyAllPhotonAuthorizer;
use Init\Photon\Authorization\DenyAllPhotonMutationAccess;
use Init\Photon\Authorization\RequestPhotonMutationAccess;
use Init\Photon\Commands\AggregateShowCommand;
use Init\Photon\Commands\AsyncOutboxWorkerCommand;
use Init\Photon\Commands\AuditExportCommand;
use Init\Photon\Commands\CorrectionChainCommand;
use Init\Photon\Commands\CorrelationShowCommand;
use Init\Photon\Commands\EventShowCommand;
use Init\Photon\Commands\PerfBudgetCommand;
use Init\Photon\Commands\PiiEraseCommand;
use Init\Photon\Commands\ReplayCatchUpCommand;
use Init\Photon\Commands\ReplayCommand;
use Init\Photon\Commands\ReplayRollbackCommand;
use Init\Photon\Commands\ReplaySwapCommand;
use Init\Photon\Commands\ReplayValidateSnapshotsCommand;
use Init\Photon\Commands\RotatePhotonPartitionsCommand;
use Init\Photon\Commands\SagaShowCommand;
use Init\Photon\Commands\SnapshotPruneCommand;
use Init\Photon\Commands\SnapshotTakeCommand;
use Init\Photon\Commands\TemporalWorkerCommand;
use Init\Photon\Commands\UpcasterTestCommand;
use Init\Photon\Contracts\PhotonAssetResolver;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\Generated\GeneratedAggregateRegistry;
use Init\Photon\Http\Middleware\ResolvePhotonLocaleContext;
use Init\Photon\Sdk\CommandBus as SdkCommandBus;
use Init\Photon\Sdk\EventStore as SdkEventStore;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Archive\ArchiveStorage;
use Init\Photon\VersionedState\Archive\FilesystemArchiveStorage;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ColdStorageMover;
use Init\Photon\VersionedState\Async\OutboxWorker;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\Async\StickyReadStore;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\DraftAwareProjectionRegistry as VersionedStateDraftAwareProjectionRegistry;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\CleanupStagedBlobActivity;
use Init\Photon\VersionedState\Files\CleanupStagedUploadsActivity;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Files\Events\FileFinalized;
use Init\Photon\VersionedState\Files\FinalizeStagedBlobActivity;
use Init\Photon\VersionedState\Files\Sagas\CleanupStagedUploadsOnEntityCreationFailure;
use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Files\Storage\LocalBlobStorage;
use Init\Photon\VersionedState\Files\Storage\S3BlobStorage;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\Http\EnsureCorrelationId;
use Init\Photon\VersionedState\Migration\LegacyImportIdentity;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationFailed;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationReverted;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\Operations\OperationProjector;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Pii\DatabaseKeyVaultDriver;
use Init\Photon\VersionedState\Pii\Events\PiiSubjectErased;
use Init\Photon\VersionedState\Pii\KeyVaultDriver;
use Init\Photon\VersionedState\Pii\PiiFieldOwnershipResolver;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Init\Photon\VersionedState\Pii\PiiSubjectEventIndex;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Rebuild\Events\RebuildTargetSwitched;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildLiveTargetProjector;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\Rebuild\RebuildTargetInverseResolver;
use Init\Photon\VersionedState\References\Events\ReferenceCreated;
use Init\Photon\VersionedState\References\Events\ReferenceRemoved;
use Init\Photon\VersionedState\References\Events\ReferenceUpdated;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\References\ReferenceProjector;
use Init\Photon\VersionedState\References\ReferenceRepository;
use Init\Photon\VersionedState\References\ReferenceResolver;
use Init\Photon\VersionedState\References\SampleManifest;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\Commands\RemoveAggregateFromRelease;
use Init\Photon\VersionedState\Releases\Commands\ScheduleRelease;
use Init\Photon\VersionedState\Releases\Commands\UpdateReleaseDetails;
use Init\Photon\VersionedState\Releases\DependencyGate;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionProjector;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleaseCreated;
use Init\Photon\VersionedState\Releases\Events\ReleaseDetailsUpdated;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailureNotified;
use Init\Photon\VersionedState\Releases\Events\ReleaseRenamed;
use Init\Photon\VersionedState\Releases\Events\ReleaseScheduled;
use Init\Photon\VersionedState\Releases\Handlers\CancelReleaseHandler;
use Init\Photon\VersionedState\Releases\Handlers\CreateReleaseHandler;
use Init\Photon\VersionedState\Releases\Handlers\PublishReleaseHandler;
use Init\Photon\VersionedState\Releases\Handlers\RemoveAggregateFromReleaseHandler;
use Init\Photon\VersionedState\Releases\Handlers\ScheduleReleaseHandler;
use Init\Photon\VersionedState\Releases\Handlers\UpdateReleaseDetailsHandler;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\ReleaseAwareProjector;
use Init\Photon\VersionedState\Releases\ReleaseProjector;
use Init\Photon\VersionedState\Releases\ReleasePublishedV1ToV2Upcaster;
use Init\Photon\VersionedState\Releases\ReleasePublisher;
use Init\Photon\VersionedState\Releases\ReleasePublishFailureNotifier;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotCandidateStore;
use Init\Photon\VersionedState\SnapshotHistoryLoader;
use Init\Photon\VersionedState\SnapshotMaterializer;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\Tracer;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\TemporalWorkerDriver;
use Init\Photon\VersionedState\Temporal\TemporalWorkflowTimer;
use Init\Photon\VersionedState\Temporal\WorkerWorkflowCatalog;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowTimer;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureCatalog;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureRegistrar;
use Init\Photon\VersionedState\TimeTravel\AggregateReconstitutor;
use Init\Photon\VersionedState\TimeTravel\AsOfQuery;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfQuery;
use Init\Photon\VersionedState\UpcasterRegistry;

/**
 * Bindings and bootstrap for the event-sourced versioned-state core:
 * event store, command bus, projector/saga registries, ReplayContext,
 * OperationalGuards, Rebuild, Temporal driver, Release lifecycle, and
 * the photon REST API routes that surface them.
 */
class VersionedStateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->commands([
            AggregateShowCommand::class,
            AuditExportCommand::class,
            AsyncOutboxWorkerCommand::class,
            CorrectionChainCommand::class,
            CorrelationShowCommand::class,
            EventShowCommand::class,
            PerfBudgetCommand::class,
            PiiEraseCommand::class,
            RotatePhotonPartitionsCommand::class,
            ReplayCommand::class,
            ReplayCatchUpCommand::class,
            ReplaySwapCommand::class,
            ReplayRollbackCommand::class,
            ReplayValidateSnapshotsCommand::class,
            SnapshotTakeCommand::class,
            SnapshotPruneCommand::class,
            SagaShowCommand::class,
            UpcasterTestCommand::class,
            TemporalWorkerCommand::class,
        ]);

        $this->app->bind(ConnectionInterface::class, function ($app) {
            return $app->make('db')->connection();
        });
        $this->app->singleton(UpcasterFixtureCatalog::class);

        $this->app->singleton(KeyVaultDriver::class, function ($app) {
            $driverClass = (string) config(
                'photon.versioned_state.pii.driver',
                DatabaseKeyVaultDriver::class,
            );

            return $app->make($driverClass);
        });
        $this->app->singleton(DatabaseKeyVaultDriver::class, function ($app) {
            return new DatabaseKeyVaultDriver($app->make('db')->connection());
        });
        $this->app->singleton(PiiFieldOwnershipResolver::class, function ($app) {
            return new PiiFieldOwnershipResolver($app->make(EventTypeRegistry::class));
        });
        $this->app->singleton(PiiKeyStore::class, function ($app) {
            return new PiiKeyStore($app->make(KeyVaultDriver::class));
        });
        $this->app->singleton(Serializer::class, function ($app) {
            return new Serializer(
                $app->make(PiiKeyStore::class),
                $app->make(PiiFieldOwnershipResolver::class),
            );
        });
        $this->app->singleton(StoredEventHydrator::class, function ($app) {
            return new StoredEventHydrator(
                $app->make(Serializer::class),
                $app->make(EventTypeRegistry::class),
                $app->make(UpcasterRegistry::class),
            );
        });
        $this->app->singleton(LocalBlobStorage::class, function () {
            return new LocalBlobStorage((array) config('photon.versioned_state.files', []));
        });
        $this->app->singleton(S3BlobStorage::class, function () {
            return new S3BlobStorage((array) config('photon.versioned_state.files', []));
        });
        $this->app->singleton(FilesystemArchiveStorage::class, function () {
            return new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', []));
        });
        $this->app->singleton(ArchiveStorage::class, function ($app) {
            return $app->make(FilesystemArchiveStorage::class);
        });
        $this->app->singleton(BlobStorage::class, function ($app) {
            $driver = (string) config('photon.versioned_state.files.driver', 's3');

            return match ($driver) {
                'local' => $app->make(LocalBlobStorage::class),
                's3', 'r2' => $app->make(S3BlobStorage::class),
                default => class_exists($driver)
                    ? $app->make($driver)
                    : $app->make(S3BlobStorage::class),
            };
        });
        $this->app['config']->set(
            'spatie-medialibrary-temporary-uploads.allowed_mimetypes',
            array_values(array_unique([
                ...(array) config('spatie-medialibrary-temporary-uploads.allowed_mimetypes', []),
                'application/json',
                'application/octet-stream',
                'text/plain',
            ])),
        );
        $this->app->singleton(FinalizeStagedBlobActivity::class, function ($app) {
            return new FinalizeStagedBlobActivity($app->make(BlobStorage::class));
        });
        $this->app->singleton(CleanupStagedBlobActivity::class, function ($app) {
            return new CleanupStagedBlobActivity($app->make(BlobStorage::class));
        });
        $this->app->singleton(CleanupStagedUploadsActivity::class);
        $this->app->singleton(StagedFileMutationCoordinator::class);

        $this->app->singleton(EventTypeRegistry::class);
        $this->app->singleton(UpcasterRegistry::class);
        $this->app->singleton(ProjectorContext::class);
        $this->app->singleton(ReplayContext::class);
        $this->app->singleton(CausationContext::class);
        $this->app->singleton(ProjectorRegistry::class);
        $this->app->singleton(StickyReadStore::class);
        $this->app->singleton(ReadBarrierRegistry::class);
        $this->app->singleton(AsyncProjectorRegistry::class);
        $this->app->singleton(SagaRegistry::class);
        $this->app->singleton(SagaLifecycleStore::class);

        $this->app->singleton(Tracer::class, function ($app) {
            $class = config('photon.versioned_state.telemetry.tracer', NullTracer::class);

            return $app->make($class);
        });

        $this->app->singleton(Metrics::class, function ($app) {
            $class = config('photon.versioned_state.telemetry.metrics', NullMetrics::class);

            return $app->make($class);
        });

        $this->app->singleton(ReadYourWritesGuard::class, function ($app) {
            return new ReadYourWritesGuard(
                $app->make(ReadBarrierRegistry::class),
                $app->make('db')->connection(),
                $app->make(StickyReadStore::class),
                (int) config('photon-filament.read_your_writes.max_attempts', 5),
                (int) config('photon-filament.read_your_writes.delay_us', 200000),
            );
        });
        $this->app->singleton(OutboxWorker::class, function ($app) {
            return new OutboxWorker(
                $app->make('db')->connection(),
                $app->make(AsyncProjectorRegistry::class),
                $app->make(StoredEventHydrator::class),
                $app->make(ProjectorContext::class),
                (int) config('photon.versioned_state.async.lease_seconds', 30),
                (int) config('photon.versioned_state.async.retry_delay_seconds', 1),
                (int) config('photon.versioned_state.async.max_attempts', 5),
                $app->make(Metrics::class),
            );
        });
        $this->app->singleton(ColdStorageMover::class, function ($app) {
            return new ColdStorageMover(
                $app->make('db')->connection(),
                $app->make(ArchiveStorage::class),
            );
        });
        $this->app->singleton(PartitionManager::class, function ($app) {
            return new PartitionManager(
                $app->make('db')->connection(),
                $app->make(ColdStorageMover::class),
                (array) config('photon.versioned_state.partitions', []),
                $app->make(Metrics::class),
            );
        });
        $this->app->singleton(OrderedEventRowSource::class, function ($app) {
            return new OrderedEventRowSource(
                $app->make('db')->connection(),
                $app->make(PartitionManager::class),
            );
        });
        $this->app->singleton(AggregateRegistry::class);
        $this->app->singleton(OperationInverseRegistry::class);
        $this->app->singleton(RebuildRegistry::class);
        $this->app->singleton(OperationalGuards::class, function ($app) {
            return new OperationalGuards(
                $app->make('db')->connection(),
                (array) config('photon.versioned_state.rebuild', []),
            );
        });
        $this->app->singleton(DraftAwareProjectionRegistry::class);
        $this->app->alias(DraftAwareProjectionRegistry::class, VersionedStateDraftAwareProjectionRegistry::class);
        $this->app->singleton(StaleDraftDetector::class);
        $this->app->singleton(DependencyGate::class);
        $this->app->singleton(ReleasePublishFailureNotifier::class);
        $this->app->singleton(WorkflowTimer::class, TemporalWorkflowTimer::class);
        $this->app->singleton(ReleasePublisher::class);
        $this->app->singleton(LegacyImportIdentity::class, function ($app) {
            return new LegacyImportIdentity($app->make('db')->connection());
        });
        $this->app->singleton(SnapshotStore::class, function ($app) {
            return new SnapshotStore($app->make('db')->connection());
        });
        $this->app->bind(SnapshotCandidateStore::class, function ($app) {
            return new SnapshotCandidateStore($app->make('db')->connection());
        });
        $this->app->bind(SnapshotHistoryLoader::class, function ($app) {
            return new SnapshotHistoryLoader(
                $app->make('db')->connection(),
                $app->make(SnapshotStore::class),
                $app->bound(OrderedEventRowSource::class) ? $app->make(OrderedEventRowSource::class) : null,
            );
        });
        $this->app->bind(SnapshotMaterializer::class, function ($app) {
            return new SnapshotMaterializer(
                $app->make('db')->connection(),
                $app->make(SnapshotStore::class),
                $app->make(AggregateRegistry::class),
                $app->make(StoredEventHydrator::class),
                $app->make(SnapshotHistoryLoader::class),
                $app->make(SnapshotCandidateStore::class),
            );
        });
        $this->app->singleton(AsOfQuery::class, function ($app) {
            return new AsOfQuery($app->make(AggregateReconstitutor::class));
        });
        $this->app->singleton(BulkAsOfQuery::class, function ($app) {
            return new BulkAsOfQuery(
                $app->make(AggregateRegistry::class),
                $app->make(OrderedEventRowSource::class),
                $app->make(AggregateReconstitutor::class),
            );
        });
        $this->app->singleton(ReleaseAggregateVersionStore::class, function ($app) {
            return new ReleaseAggregateVersionStore($app->make('db')->connection());
        });
        $this->app->singleton(EventStore::class, function ($app) {
            return new EventStore(
                $app->make('db')->connection(),
                $app->make(Serializer::class),
                $app->make(StoredEventHydrator::class),
                $app->make(ProjectorRegistry::class),
                $app->make(ProjectorContext::class),
                $app->make(ReleaseAggregateVersionStore::class),
                $app->make(SnapshotStore::class),
                $app->make(AggregateRegistry::class),
                $app->make(CausationContext::class),
                $app->make(OperationInverseRegistry::class),
                $app->make(PersistedEventSagaStarter::class),
                (int) config('photon.versioned_state.snapshot_threshold', 100),
                $app->make(Tracer::class),
                $app->make(Metrics::class),
                $app->make(AsyncProjectorRegistry::class),
                $app->make(OrderedEventRowSource::class),
                $app->make(PartitionManager::class),
                $app->make(SnapshotMaterializer::class),
                $app->make(SnapshotHistoryLoader::class),
                $app->make(SnapshotCandidateStore::class),
                $app->make(PiiSubjectEventIndex::class),
            );
        });
        $this->app->singleton(OperationReverter::class, function ($app) {
            return new OperationReverter(
                $app->make('db')->connection(),
                $app->make(EventStore::class),
                $app->make(Serializer::class),
                $app->make(WorkflowClient::class),
                $app->make(SagaRegistry::class),
                $app->make(PhotonMutationAccess::class),
            );
        });
        $this->app->singleton(ProjectionModelRegistry::class);
        $this->app->singleton(SampleManifest::class);
        $this->app->singleton(ReferenceProjector::class, function ($app) {
            return new ReferenceProjector($app->make('db')->connection());
        });
        $this->app->singleton(OperationProjector::class, function ($app) {
            return new OperationProjector(
                $app->make('db')->connection(),
                $app->make(ProjectorContext::class),
            );
        });
        $this->app->singleton(RebuildLiveTargetProjector::class, function ($app) {
            return new RebuildLiveTargetProjector(
                $app->make('db')->connection(),
            );
        });
        $this->app->singleton(ReferenceRepository::class, function ($app) {
            return new ReferenceRepository($app->make('db')->connection());
        });
        $this->app->singleton(ReferenceResolver::class, function ($app) {
            return new ReferenceResolver(
                $app->make(EventStore::class),
                $app->make(AsOfQuery::class),
                $app->make(AggregateRegistry::class),
                $app->make(ProjectionModelRegistry::class),
                $app->make(SampleManifest::class),
            );
        });

        $this->app->singleton(CommandBus::class, function ($app) {
            return new CommandBus(
                $app,
                $app->make('db')->connection(),
                $app->make(EventStore::class),
                $app->make(CausationContext::class),
                $app->make(Tracer::class),
                $app->make(Metrics::class),
            );
        });
        $this->app->alias(EventStore::class, SdkEventStore::class);
        $this->app->alias(CommandBus::class, SdkCommandBus::class);

        $this->app->singleton(WorkflowClient::class, function ($app) {
            $config = (array) config('photon.versioned_state.temporal', []);
            /** @var TemporalDriver|null $driver */
            $driver = $app->bound(TemporalDriver::class)
                ? $app->make(TemporalDriver::class)
                : null;

            $logger = static function (string $message): void {
                if (function_exists('logger')) {
                    logger()->warning($message);
                }
            };

            return new WorkflowClient(
                $driver,
                [
                    'address' => (string) ($config['address'] ?? ''),
                    'namespace' => (string) ($config['namespace'] ?? 'default'),
                    'task_queue' => (string) ($config['task_queue'] ?? 'default'),
                    'search_attributes_enabled' => (bool) ($config['search_attributes_enabled'] ?? false),
                    'reconnect' => [
                        'max_attempts' => (int) (($config['reconnect']['max_attempts'] ?? 5)),
                        'base_delay_ms' => (int) (($config['reconnect']['base_delay_ms'] ?? 200)),
                    ],
                ],
                \Closure::fromCallable($logger),
            );
        });
        $this->app->singleton(WorkerWorkflowCatalog::class, function ($app) {
            return new WorkerWorkflowCatalog($app->make(SagaRegistry::class));
        });
        $this->app->singleton('photon.temporal.worker_factory', function ($app) {
            return function (string $queue) use ($app): void {
                if (! $app->bound(TemporalDriver::class)) {
                    throw new \LogicException('No TemporalDriver is bound.');
                }

                $driver = $app->make(TemporalDriver::class);

                if (! $driver instanceof TemporalWorkerDriver) {
                    throw new \LogicException(sprintf(
                        'TemporalDriver [%s] does not implement %s.',
                        $driver::class,
                        TemporalWorkerDriver::class,
                    ));
                }

                $driver->runWorker(
                    $queue,
                    $app->make(WorkerWorkflowCatalog::class)->workflowClasses(),
                );
            };
        });

        $this->app->singleton(PhotonAuthorizer::class, function () {
            $authorizerClass = config('photon.authorizer', DenyAllPhotonAuthorizer::class);

            return $this->app->make($authorizerClass);
        });
        $this->app->singleton(PhotonMutationAccess::class, function () {
            $accessClass = config('photon.mutation_access', RequestPhotonMutationAccess::class);

            if ($accessClass === false) {
                $accessClass = DenyAllPhotonMutationAccess::class;
            }

            return $this->app->make($accessClass);
        });
        $this->app->singleton(PhotonAssetResolver::class, function () {
            $resolverClass = config('photon.asset_resolver', PassthroughPhotonAssetResolver::class);

            return $this->app->make($resolverClass);
        });
    }

    public function boot(): void
    {
        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(ReferenceCreated::class);
        $eventTypes->register(ReferenceUpdated::class);
        $eventTypes->register(ReferenceRemoved::class);
        $eventTypes->register(FileFinalized::class);
        $eventTypes->register(EntityCreationFailed::class);
        $eventTypes->register(OperationStarted::class);
        $eventTypes->register(OperationProgress::class);
        $eventTypes->register(OperationCompleted::class);
        $eventTypes->register(OperationFailed::class);
        $eventTypes->register(PiiSubjectErased::class);
        $eventTypes->register(OperationReverted::class);
        $eventTypes->register(ReleaseCreated::class);
        $eventTypes->register(ReleaseRenamed::class);
        $eventTypes->register(ReleaseDetailsUpdated::class);
        $eventTypes->register(ReleaseScheduled::class);
        $eventTypes->register(ReleaseCancelled::class);
        $eventTypes->register(ReleasePublished::class);
        $eventTypes->register(ReleasePublishFailed::class);
        $eventTypes->register(ReleasePublishFailureNotified::class);
        $eventTypes->register(DraftMarkedStale::class);
        $eventTypes->register(DraftRebased::class);
        $eventTypes->register(DraftConflictResolved::class);
        $eventTypes->register(RebuildTargetSwitched::class);
        $eventTypes->register(AggregateRemovedFromRelease::class);

        $projectorRegistry = $this->app->make(ProjectorRegistry::class);
        $projectorRegistry->register($this->app->make(ReferenceProjector::class));
        $projectorRegistry->register($this->app->make(OperationProjector::class));
        $projectorRegistry->register($this->app->make(DraftAwareProjectionProjector::class));
        $projectorRegistry->register($this->app->make(ReleaseProjector::class));
        $projectorRegistry->register($this->app->make(ReleaseAwareProjector::class));
        $projectorRegistry->register($this->app->make(RebuildLiveTargetProjector::class));

        $aggregateRegistry = $this->app->make(AggregateRegistry::class);
        $aggregateRegistry->register(Operation::TYPE, Operation::class);
        $aggregateRegistry->register(Release::TYPE, Release::class);

        $sagas = $this->app->make(SagaRegistry::class);
        if (! $sagas->hasWorkflowClass(CleanupStagedUploadsOnEntityCreationFailure::class)) {
            $sagas->register(
                CleanupStagedUploadsOnEntityCreationFailure::class,
                EntityCreationFailed::class,
            );
        }

        $bus = $this->app->make(CommandBus::class);
        $bus->register(CreateRelease::class, CreateReleaseHandler::class);
        $bus->register(UpdateReleaseDetails::class, UpdateReleaseDetailsHandler::class);
        $bus->register(ScheduleRelease::class, ScheduleReleaseHandler::class);
        $bus->register(CancelRelease::class, CancelReleaseHandler::class);
        $bus->register(PublishRelease::class, PublishReleaseHandler::class);
        $bus->register(RemoveAggregateFromRelease::class, RemoveAggregateFromReleaseHandler::class);

        $upcasters = $this->app->make(UpcasterRegistry::class);
        $upcasters->register(
            ReleasePublished::class,
            1,
            new ReleasePublishedV1ToV2Upcaster,
        );
        $this->app->make(UpcasterFixtureRegistrar::class)->registerConfigured(
            (array) config('photon.versioned_state.upcaster_fixtures', []),
        );

        $this->app->make(OperationInverseRegistry::class)->register(
            new RebuildTargetInverseResolver,
        );

        $this->app->make(ReadBarrierRegistry::class)->register(
            new AggregateStateReadBarrier(
                $this->app->make('db')->connection(),
                ReleaseResource::readYourWritesSurface(),
                ReleaseView::class,
                relevantProjectors: [],
            ),
        );

        $rebuildRegistry = $this->app->make(RebuildRegistry::class);
        foreach ((array) config('photon.versioned_state.rebuild.definitions', []) as $definition) {
            $rebuildRegistry->register($this->app->make($definition));
        }

        GeneratedAggregateRegistry::register($this->app);

        $middleware = array_values(array_unique([
            EnsureCorrelationId::class,
            ResolvePhotonLocaleContext::class,
            ...((array) config('photon.middleware', ['api'])),
        ]));

        Route::prefix((string) config('photon.route_prefix', 'photon/v1'))
            ->middleware($middleware)
            ->group(__DIR__.'/../../routes/api.php');
    }
}
