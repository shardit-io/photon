<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Branches\DbImportedProfileBranchReader;
use Init\Photon\Profile\Branches\DbProfileBranchProjectionStore;
use Init\Photon\Profile\Branches\ImportedProfileBranchReader;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;
use Init\Photon\Profile\Branches\ProfileBranchProjectionWriter;
use Init\Photon\Profile\Branches\ProfileBranchSourceRevisionValidationContext;
use Init\Photon\Profile\Branches\ReadOnlyProfileBranchProjectionReader;
use Init\Photon\Profile\Commands\ActivateProfile;
use Init\Photon\Profile\Commands\AttachProfileRevisionToRelease;
use Init\Photon\Profile\Commands\CommitWorkspace;
use Init\Photon\Profile\Commands\CreateBranch;
use Init\Photon\Profile\Commands\CreateProfile;
use Init\Photon\Profile\Commands\LockMainBranch;
use Init\Photon\Profile\Commands\MergeBranches;
use Init\Photon\Profile\Console\ProfileImportLegacyAuditsCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyBranchesCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyCommand;
use Init\Photon\Profile\Console\ProfileImportLegacyRevisionsCommand;
use Init\Photon\Profile\Events\ProfileActivated;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileBranchesMerged;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\Profile\Events\ProfileMainBranchLocked;
use Init\Photon\Profile\Events\ProfileRevisionAttachedToRelease;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profile\Events\WorkspaceCommitted;
use Init\Photon\Profile\Handlers\ActivateProfileHandler;
use Init\Photon\Profile\Handlers\AttachProfileRevisionToReleaseHandler;
use Init\Photon\Profile\Handlers\CommitWorkspaceHandler;
use Init\Photon\Profile\Handlers\CreateBranchHandler;
use Init\Photon\Profile\Handlers\CreateProfileHandler;
use Init\Photon\Profile\Handlers\LockMainBranchHandler;
use Init\Photon\Profile\Handlers\MergeBranchesHandler;
use Init\Photon\Profile\Projectors\ProfileProjector;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\Profile\Releases\ProfileReleasePreviewDriver;
use Init\Photon\Profile\Releases\ProfileReleasePublishDriver;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\ProfileSeeding\PhotonProfileSeedSnapshotFactory;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Http\EnsureCorrelationId;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;

/**
 * Bindings, projector wiring, command-bus routes, and HTTP endpoints
 * for the Profile bounded context (Profile aggregate + ProfileView
 * read-model + workspace/branch/release lifecycle).
 */
class ProfileServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->commands([
            ProfileImportLegacyCommand::class,
            ProfileImportLegacyRevisionsCommand::class,
            ProfileImportLegacyBranchesCommand::class,
            ProfileImportLegacyAuditsCommand::class,
        ]);

        $this->app->singleton(DbProfileBranchProjectionStore::class);
        $this->app->singleton(ReadOnlyProfileBranchProjectionReader::class);
        $this->app->singleton(DbImportedProfileBranchReader::class);
        $this->app->singleton(ImportedProfileBranchReader::class, DbImportedProfileBranchReader::class);
        $this->app->singleton(ProfileBranchProjectionReader::class, ReadOnlyProfileBranchProjectionReader::class);
        $this->app->singleton(ProfileBranchProjectionWriter::class, DbProfileBranchProjectionStore::class);
        $this->app->singleton(ProfileBranchSourceRevisionValidationContext::class);
        $this->app->singleton(PhotonProfileSeedSnapshotFactory::class);
        $this->app->singleton(WebsiteProfileManager::class);
        $this->app->singleton(PhotonProfileTemplateRegistry::class);
        $this->app->singleton(ProfileProjector::class);
    }

    public function boot(): void
    {
        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(ProfileAuditImported::class);
        $eventTypes->register(ProfileBranchImported::class);
        $eventTypes->register(ProfileSnapshotImported::class);
        $eventTypes->register(ProfileCreated::class);
        $eventTypes->register(ProfileActivated::class);
        $eventTypes->register(ProfileMainBranchLocked::class);
        $eventTypes->register(ProfileBranchCreated::class);
        $eventTypes->register(ProfileWasBranched::class);
        $eventTypes->register(WorkspaceCommitted::class);
        $eventTypes->register(ProfileBranchesMerged::class);
        $eventTypes->register(ProfileRevisionAttachedToRelease::class);

        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(ProfileProjector::class),
        );

        $this->app->make(AggregateRegistry::class)->register(
            Profile::TYPE,
            Profile::class,
        );

        $this->app->make(DraftAwareProjectionRegistry::class)->register(
            new DraftAwareProjectionRegistration(
                aggregateType: Profile::TYPE,
                projectionClass: ProfileView::class,
                table: 'photon_profile_views',
                releasePreview: new ReleasePreviewDefinition(
                    aggregateType: Profile::TYPE,
                    payloadColumn: 'release_payload',
                    aggregateVersionColumn: 'release_aggregate_version',
                    driverClass: ProfileReleasePreviewDriver::class,
                ),
                releasePublishDriver: ProfileReleasePublishDriver::class,
            ),
        );

        $bus = $this->app->make(CommandBus::class);
        $bus->register(CreateProfile::class, CreateProfileHandler::class);
        $bus->register(ActivateProfile::class, ActivateProfileHandler::class);
        $bus->register(LockMainBranch::class, LockMainBranchHandler::class);
        $bus->register(CreateBranch::class, CreateBranchHandler::class);
        $bus->register(CommitWorkspace::class, CommitWorkspaceHandler::class);
        $bus->register(MergeBranches::class, MergeBranchesHandler::class);
        $bus->register(AttachProfileRevisionToRelease::class, AttachProfileRevisionToReleaseHandler::class);

        $rebuildRegistry = $this->app->make(RebuildRegistry::class);
        if ($rebuildRegistry->for(ProfileProjectionRebuildDefinition::TYPE) === null) {
            $rebuildRegistry->register(
                $this->app->make(ProfileProjectionRebuildDefinition::class),
            );
        }

        Route::prefix((string) config('photon.profiles_route_prefix', 'api/photon-profiles/v1'))
            ->middleware(array_values(array_unique([
                EnsureCorrelationId::class,
                ...((array) config('photon.profiles_middleware', ['api'])),
            ])))
            ->group(__DIR__.'/../../routes/profiles.php');
    }
}
