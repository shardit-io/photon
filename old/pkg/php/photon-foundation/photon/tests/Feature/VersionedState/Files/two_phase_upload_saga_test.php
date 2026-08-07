<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\Events\FileFinalized;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\Storage\LocalBlobStorage;
use Init\Photon\VersionedState\Files\TwoPhaseUploadRequest;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

it('finalizes the staged blob and appends an internal FileFinalized event', function (): void {
    Storage::fake('blob-staging');
    Storage::fake('blob-permanent');

    Config::set('filesystems.disks.blob-staging', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/blob-staging')]);
    Config::set('filesystems.disks.blob-permanent', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/blob-permanent')]);

    Storage::disk('blob-staging')->put('staging/publication/uploaded.png', 'png-body');

    app()->instance(BlobStorage::class, new LocalBlobStorage([
        'staging_disk' => 'blob-staging',
        'permanent_disk' => 'blob-permanent',
        'staging_prefix' => 'staging',
        'permanent_prefix' => 'permanent',
    ]));

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(FileFinalized::class);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $store->append(
        new class('publication', 'pub-1', 1, 'seed', PermanentBlobReference::fromStoredKey('permanent/seed.png')) extends Event
        {
            public function __construct(
                public readonly string $aggregateType,
                public readonly string $aggregateId,
                public readonly int $aggregateVersion,
                public readonly string $field,
                public readonly PermanentBlobReference $permanentBlob,
            ) {
                parent::__construct();
            }

            public static function schemaVersion(): int
            {
                return 1;
            }
        },
        'publication',
        'pub-1',
        0,
    );

    $saga = app(TwoPhaseUploadWorkflow::class);
    $context = new WorkflowContext('corr-files-1', 'cmd-files-1', actor: 'User:1|Tester');
    $result = $saga->execute($context, TwoPhaseUploadRequest::finalize(
        aggregateType: 'publication',
        aggregateId: 'pub-1',
        aggregateVersion: 1,
        field: 'hero_image',
        stagedBlob: new StagedBlobReference('staging/publication/uploaded.png', 'uploaded.png', 'image/png', 8, 'abc'),
    ));

    expect($result)->not->toBeNull()
        ->and(Storage::disk('blob-permanent')->exists($result->key))->toBeTrue();

    $events = iterator_to_array($store->loadStream('publication', 'pub-1'));
    expect(collect($events)->contains(fn ($event) => $event instanceof FileFinalized && $event->field === 'hero_image'))->toBeTrue();
});

it('cleans up the staging blob on compensation', function (): void {
    Storage::fake('blob-staging');

    Storage::disk('blob-staging')->put('staging/publication/failed.png', 'png-body');

    app()->instance(BlobStorage::class, new LocalBlobStorage([
        'staging_disk' => 'blob-staging',
        'permanent_disk' => 'blob-permanent',
        'staging_prefix' => 'staging',
        'permanent_prefix' => 'permanent',
    ]));

    $saga = app(TwoPhaseUploadWorkflow::class);
    $context = new WorkflowContext('corr-files-2', 'cmd-files-2');

    $saga->execute($context, TwoPhaseUploadRequest::cleanup(
        aggregateType: 'publication',
        aggregateId: 'pub-1',
        field: 'hero_image',
        stagedBlob: new StagedBlobReference('staging/publication/failed.png', 'failed.png'),
    ));

    Storage::disk('blob-staging')->assertMissing('staging/publication/failed.png');
});
