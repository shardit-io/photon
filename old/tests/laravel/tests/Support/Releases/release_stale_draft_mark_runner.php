<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\DraftMergeResult;
use Init\Photon\VersionedState\Releases\DraftMergeSurface;
use Init\Photon\VersionedState\Releases\DraftMergeSurfaceProvider;
use Init\Photon\VersionedState\Releases\ReleasePublishDriver;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$releaseId = (string) ($argv[1] ?? '');
$aggregateType = (string) ($argv[2] ?? '');
$table = (string) ($argv[3] ?? '');

if ($releaseId === '' || $aggregateType === '' || $table === '') {
    throw new InvalidArgumentException('Usage: release_stale_draft_mark_runner.php <releaseId> <aggregateType> <table>');
}

final class ReleaseStaleDraftRunnerProvider implements DraftMergeSurfaceProvider
{
    public function __construct(
        private readonly string $aggregateType,
    ) {}

    public function surface(string $aggregateId, ?string $releaseId = null): ?DraftMergeSurface
    {
        return new DraftMergeSurface(
            aggregateType: $this->aggregateType,
            aggregateId: $aggregateId,
            releaseId: $releaseId,
            draftBaseEventId: '00000000-0000-0000-0000-000000000001',
            currentEventId: '00000000-0000-0000-0000-000000000002',
            base: ['en' => ['title' => 'Base', 'excerpt' => 'Base']],
            current: ['en' => ['title' => 'Released', 'excerpt' => 'Base']],
            draft: ['en' => ['title' => 'Base', 'excerpt' => 'Draft']],
            draftChangedPaths: ['en.excerpt'],
            releasedChangedPaths: ['en.title'],
        );
    }

    public function autoRebase(DraftMergeSurface $surface): DraftMergeResult
    {
        throw new LogicException('Not used by this runner.');
    }

    public function resolveManual(DraftMergeSurface $surface, array $fieldSelections): DraftMergeResult
    {
        throw new LogicException('Not used by this runner.');
    }
}

final class ReleaseStaleDraftRunnerDriver implements ReleasePublishDriver
{
    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry {
        return new ReleasePublishManifestEntry(
            aggregateType: $aggregate->aggregateType,
            aggregateId: $aggregate->aggregateId,
            releaseVersion: $releaseVersion,
            liveVersionBefore: 0,
            liveVersionAfter: 0,
            summary: ['mode' => 'runner-fixture'],
        );
    }
}

app(DraftAwareProjectionRegistry::class)->register(new DraftAwareProjectionRegistration(
    aggregateType: $aggregateType,
    projectionClass: Model::class,
    table: $table,
    releasePublishDriver: ReleaseStaleDraftRunnerDriver::class,
    mergeSurfaceProvider: ReleaseStaleDraftRunnerProvider::class,
));
app()->instance(ReleaseStaleDraftRunnerProvider::class, new ReleaseStaleDraftRunnerProvider($aggregateType));

app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class implements PhotonAuthorizer
{
    public function canManage(Request $request, string $documentKey): bool
    {
        return true;
    }
});

app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class implements PhotonMutationAccess
{
    public function authorize(string $documentKey): string
    {
        return 'runner:release-publish';
    }
});

$startedAt = microtime(true);
$manifest = app(CommandBus::class)->dispatch(new PublishRelease(
    aggregateId: $releaseId,
    expectedAggregateVersion: 1,
));
$durationMs = (int) round((microtime(true) - $startedAt) * 1000);

echo json_encode([
    'status' => 'published',
    'release_id' => $releaseId,
    'aggregate_type' => $aggregateType,
    'duration_ms' => $durationMs,
    'entry_count' => count($manifest->entries()),
], JSON_THROW_ON_ERROR);
