<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Init\Photon\Models\PhotonDocument;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
});

it('creates a temporary media payload for authenticated admins', function () {
    Sanctum::actingAs(makeAdminUser());

    $response = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('gallery-card.png'),
        'context' => 'photon',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('upload.kind', 'temporary-upload')
        ->assertJsonPath('upload.mimeType', 'image/png');

    expect($response->json('upload.id'))->not->toBeEmpty();
    expect(TemporaryUpload::query()->count())->toBe(1);
});

it('rejects photon temporary uploads for authenticated users without builder access', function () {
    Sanctum::actingAs(UserFactory::new()->create());

    $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('blocked-gallery-card.png'),
        'context' => 'photon',
    ])
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not allowed to upload Photon media.');

    expect(TemporaryUpload::query()->count())->toBe(0);
});

it('keeps non-photon temporary uploads available to authenticated users', function () {
    Sanctum::actingAs(UserFactory::new()->create());

    $response = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('generic-gallery-card.png'),
        'context' => 'generic-media',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('upload.context', 'generic-media');

    expect(TemporaryUpload::query()->count())->toBe(1);
});

it('finalizes temporary uploads into photon document media on save', function () {
    Sanctum::actingAs(makeAdminUser());

    $temporaryUpload = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('hero-upload.png'),
        'context' => 'photon',
    ])->assertCreated()->json('upload');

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

    $temporaryUpload = $this->postJson('/api/temporary-uploads/v1/uploads', [
        'file' => fakePngUpload('resave-hero-upload.png'),
        'context' => 'photon',
    ])->assertCreated()->json('upload');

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
    $path = tempnam(sys_get_temp_dir(), 'photon-media-');

    if ($path === false) {
        throw new RuntimeException('Failed to allocate temporary file.');
    }

    file_put_contents(
        $path,
        base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WnSUs0AAAAASUVORK5CYII=',
            true,
        ) ?: '',
    );

    return new UploadedFile(
        $path,
        $name,
        'image/png',
        null,
        true,
    );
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
