<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Models\PhotonDocument;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Files\Sagas\CleanupStagedUploadsOnEntityCreationFailure;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

class TemporaryUploadCleanupCreateFailureModel extends Model
{
    protected $guarded = [];

    public static mixed $queryMock = null;

    public static function query(): mixed
    {
        return self::$queryMock ?? parent::query();
    }
}

class TemporaryUploadCleanupCreateFailureCommand extends Command
{
    public function __construct(public readonly string $id) {}
}

class TemporaryUploadCleanupCreateFailureResource extends EventSourcedResource
{
    public static function getModel(): string
    {
        return TemporaryUploadCleanupCreateFailureModel::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new TemporaryUploadCleanupCreateFailureCommand($newId);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        throw new LogicException('Not used in this fixture.');
    }

    public static function commandForDelete(Model $record): Command
    {
        throw new LogicException('Not used in this fixture.');
    }

    public static function fileUploadAggregateType(): string
    {
        return 'temporary-upload-create-failure';
    }
}

class TemporaryUploadCleanupCreateFailurePage
{
    use DispatchesEventSourcedMutations;

    public static function getResource(): string
    {
        return TemporaryUploadCleanupCreateFailureResource::class;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Model
    {
        return $this->handleRecordCreation($data);
    }
}

final class ImmediatePhotonWorkflowDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflowClass:string,args:list<mixed>}> */
    public array $started = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        $this->started[] = [
            'workflowId' => $workflowId,
            'workflowClass' => $workflowClass,
            'args' => $args,
        ];

        $workflow = app($workflowClass);

        if (method_exists($workflow, 'run')) {
            $result = $workflow->run(...$args);
            if ($result instanceof \Generator) {
                iterator_to_array($result);
            }
        } elseif (method_exists($workflow, 'execute')) {
            $result = $workflow->execute(...$args);
            if ($result instanceof \Generator) {
                iterator_to_array($result);
            }
        }

        return new StartedWorkflow(
            $workflowClass,
            $workflowId,
            'run-'.count($this->started),
            $taskQueue,
        );
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return false;
    }
}

beforeEach(function (): void {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
});

it('creates a temporary media payload for authenticated admins', function () {
    Sanctum::actingAs(makeAdminUser());

    $response = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePngUpload('gallery-card.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    );

    $response
        ->assertCreated()
        ->assertJsonPath('upload.kind', 'temporary-upload')
        ->assertJsonPath('upload.mimeType', 'image/png');

    expect($response->json('upload.id'))->not->toBeEmpty();
    expect(TemporaryUpload::query()->count())->toBe(1);
});

it('rejects photon temporary uploads for authenticated users without builder access', function () {
    Sanctum::actingAs(UserFactory::new()->create());

    $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePngUpload('blocked-gallery-card.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not allowed to upload Photon media.');

    expect(TemporaryUpload::query()->count())->toBe(0);
});

it('keeps non-photon temporary uploads available to authenticated users', function () {
    Sanctum::actingAs(UserFactory::new()->create());

    $response = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'generic-media'],
        [],
        ['file' => fakePngUpload('generic-gallery-card.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    );

    $response
        ->assertCreated()
        ->assertJsonPath('upload.context', 'generic-media');

    expect(TemporaryUpload::query()->count())->toBe(1);
});

it('finalizes temporary uploads into photon document media on save', function () {
    Sanctum::actingAs(makeAdminUser());

    $temporaryUpload = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePngUpload('hero-upload.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )->assertCreated()->json('upload');

    $document = [
        'id' => 'photon-home',
        'name' => 'Photon Showcase',
        'route' => '/',
        'updatedAt' => now()->toISOString(),
        'blocks' => [
            [
                'id' => 'hero-spotlight',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'eyebrow' => 'Package-first builder system',
                    'title' => 'Builder with real media pipeline',
                    'body' => 'Temporary uploads should finalize into document media on save.',
                    'primaryLabel' => 'Primary CTA',
                    'primaryHref' => '#primary',
                    'secondaryLabel' => 'Secondary CTA',
                    'secondaryHref' => '#secondary',
                    'spotlightLabel' => 'Spotlight label',
                    'spotlightValue' => 'Spotlight value',
                    'imageUrl' => temporaryUploadToBuilderMediaPayload($temporaryUpload),
                    'imageAlt' => 'Uploaded builder asset',
                ],
            ],
        ],
    ];

    $response = $this->putJson('/api/photon/v1/documents/home', [
        'document' => $document,
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('document.blocks.0.props.imageUrl.kind', 'media')
        ->assertJsonPath('document.blocks.0.props.imageUrl.temporaryUploadId', null);

    $mediaId = $response->json('document.blocks.0.props.imageUrl.mediaId');

    expect($mediaId)
        ->toBeString()
        ->not->toBe('');
    expect(TemporaryUpload::query()->count())->toBe(0);

    $record = PhotonDocument::query()
        ->where('document_key', 'home')
        ->firstOrFail();

    expect($record->getMedia('photon-assets'))->toHaveCount(1);
    expect($record->document['blocks'][0]['props']['imageUrl']['mediaId'])->toBe($mediaId);
});

it('can resave finalized photon media payloads with uuid media ids', function () {
    Sanctum::actingAs(makeAdminUser());

    $temporaryUpload = $this->call(
        'POST',
        '/api/temporary-uploads/v1/uploads',
        ['context' => 'photon'],
        [],
        ['file' => fakePngUpload('resave-hero-upload.png')],
        ['HTTP_ACCEPT' => 'application/json'],
    )->assertCreated()->json('upload');

    $document = [
        'id' => 'photon-home',
        'name' => 'Photon Showcase',
        'route' => '/',
        'updatedAt' => now()->toISOString(),
        'blocks' => [
            [
                'id' => 'hero-spotlight',
                'module' => 'marketing-demo',
                'type' => 'hero-spotlight',
                'props' => [
                    'title' => 'Builder with real media pipeline',
                    'imageUrl' => temporaryUploadToBuilderMediaPayload($temporaryUpload),
                    'imageAlt' => 'Uploaded builder asset',
                ],
            ],
        ],
    ];

    $firstResponse = $this->putJson('/api/photon/v1/documents/home', [
        'document' => $document,
    ])->assertOk();

    $finalizedDocument = $firstResponse->json('document');
    $mediaId = $finalizedDocument['blocks'][0]['props']['imageUrl']['mediaId'];

    $this->putJson('/api/photon/v1/documents/home', [
        'document' => $finalizedDocument,
    ])
        ->assertOk()
        ->assertJsonPath('document.blocks.0.props.imageUrl.mediaId', $mediaId);

    $record = PhotonDocument::query()
        ->where('document_key', 'home')
        ->firstOrFail();

    expect($record->getMedia('photon-assets'))->toHaveCount(1);
});

it('cleans staged blobs automatically when entity creation fails after dispatch', function () {
    config()->set('photon.versioned_state.files.driver', 'local');
    config()->set('photon.versioned_state.files.staging_disk', 'public');
    config()->set('photon.versioned_state.files.permanent_disk', 'public');
    config()->set('photon.versioned_state.temporal.address', 'temporal://tests');

    $driver = new ImmediatePhotonWorkflowDriver;
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal://tests',
        'namespace' => 'default',
        'task_queue' => 'photon-tests',
        'search_attributes_enabled' => false,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app()->forgetInstance(StagedFileMutationCoordinator::class);
    app()->forgetInstance(PersistedEventSagaStarter::class);
    app()->forgetInstance(EventStore::class);

    $handler = new class
    {
        public function handle(TemporaryUploadCleanupCreateFailureCommand $command): string
        {
            return $command->id;
        }
    };

    app(CommandBus::class)->register(TemporaryUploadCleanupCreateFailureCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = \Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(null);
    $queryMock->shouldReceive('findOrFail')->once()->andThrow(new Illuminate\Database\Eloquent\ModelNotFoundException('Projection missing after dispatch'));
    TemporaryUploadCleanupCreateFailureModel::$queryMock = $queryMock;

    $user = makeAdminUser();
    Sanctum::actingAs($user);

    $stagedUpload = stagedBlobPayload('failed-create.png', (string) $user->id);

    expect(Storage::disk('public')->exists($stagedUpload['stagingKey']))->toBeTrue();

    $page = new TemporaryUploadCleanupCreateFailurePage;

    expect(fn () => $page->create([
        'heroImage' => $stagedUpload,
    ]))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class, 'Projection missing after dispatch');

    expect(Storage::disk('public')->exists($stagedUpload['stagingKey']))->toBeFalse();

    TemporaryUploadCleanupCreateFailureModel::$queryMock = null;
});


it('backfills updatedAt when saving a photon document', function () {
    Sanctum::actingAs(makeAdminUser());

    $response = $this->putJson('/api/photon/v1/documents/home', [
        'document' => [
            'id' => 'photon-home',
            'name' => 'Photon Showcase',
            'route' => '/',
            'blocks' => [],
        ],
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('document.id', 'photon-home')
        ->assertJsonPath('document.name', 'Photon Showcase')
        ->assertJsonPath('document.route', '/')
        ->assertJsonPath('document.blocks', []);

    expect($response->json('document.updatedAt'))
        ->toBeString()
        ->not->toBe('');

    $record = PhotonDocument::query()
        ->where('document_key', 'home')
        ->firstOrFail();

    expect($record->document['updatedAt'])
        ->toBeString()
        ->not->toBe('');
});

function makeAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function fakePngUpload(string $name): UploadedFile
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
 * @return array<string, scalar|null>
 */
function stagedBlobPayload(string $name, ?string $userId = null): array
{
    $contents = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WnSUs0AAAAASUVORK5CYII=',
        true,
    );

    if ($contents === false) {
        throw new RuntimeException('Failed to decode staged upload fixture.');
    }

    $key = 'staging/test/'.uniqid('failed-create-', true).'-'.$name;
    Storage::disk('public')->put($key, $contents);

    $reference = new StagedBlobReference(
        stagingKey: $key,
        originalFilename: $name,
        contentType: 'image/png',
        sizeBytes: strlen($contents),
        checksum: hash('sha256', $contents),
        uploadedBy: $userId ?? 'test-user',
        context: 'photon',
    );
    
    // Use the codec to sign it
    $encoded = BlobReferenceCodec::encode($reference);
    return BlobReferenceCodec::decode($encoded)->toArray();
}

/**
 * @param  array<string, mixed>  $temporaryUpload
 * @return array<string, mixed>
 */
function temporaryUploadToBuilderMediaPayload(array $temporaryUpload): array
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
