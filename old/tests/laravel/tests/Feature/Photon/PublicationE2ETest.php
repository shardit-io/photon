<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Symfony\Component\Process\Process;

it('covers publication revision history restore flow, correction link rendering, and correction-safe concurrency', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function bindPublicationE2eAccess(array $allowedDocumentKeys): void
{
    app()->bind(Init\Photon\Contracts\PhotonAuthorizer::class, static fn (): Init\Photon\Contracts\PhotonAuthorizer => new class($allowedDocumentKeys) implements Init\Photon\Contracts\PhotonAuthorizer
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function canManage(Illuminate\Http\Request $request, string $documentKey): bool
        {
            return Illuminate\Support\Facades\Auth::user() !== null
                && in_array($documentKey, $this->allowedDocumentKeys, true);
        }
    });

    app()->bind(Init\Photon\Contracts\PhotonMutationAccess::class, static fn (): Init\Photon\Contracts\PhotonMutationAccess => new class($allowedDocumentKeys) implements Init\Photon\Contracts\PhotonMutationAccess
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                throw new Illuminate\Auth\Access\AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            $actor = Init\Photon\Authorization\CurrentActorResolver::standardize(Illuminate\Support\Facades\Auth::user());

            if ($actor === null) {
                throw new Illuminate\Auth\Access\AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            return $actor;
        }
    });
}

function makePublicationE2eAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function authenticatePublicationE2eActor(App\Models\User $user): void
{
    Illuminate\Support\Facades\Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    Laravel\Sanctum\Sanctum::actingAs($user);
    app('request')->setUserResolver(static fn (): App\Models\User => $user);
}

function publicationE2ePayload(string $title, ?string $excerpt = null): array
{
    return Init\Publication\Support\PublicationPayload::normalize([
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $excerpt,
                'content' => [
                    'type' => 'doc',
                    'content' => [],
                ],
            ],
        ],
    ]);
}

bindPublicationE2eAccess(['publications', 'publications.blog']);

$editor = makePublicationE2eAdminUser();
$corrector = makePublicationE2eAdminUser();
$parallelEditor = makePublicationE2eAdminUser();
$publicationId = (string) Illuminate\Support\Str::uuid7();
$slugSuffix = substr(str_replace('-', '', $publicationId), -8);

authenticatePublicationE2eActor($editor);

$bus = app(Init\Photon\VersionedState\CommandBus::class);
$bus->dispatch(new Init\Publication\Commands\CreatePublication(
    aggregateId: $publicationId,
    entityCode: 'blog',
    slug: 'publication-e2e-'.$slugSuffix,
    payload: publicationE2ePayload('Initial title', 'Initial excerpt'),
    expectedAggregateVersion: 0,
));
$bus->dispatch(new Init\Publication\Commands\SavePublicationDraft(
    aggregateId: $publicationId,
    payload: publicationE2ePayload('Edited draft', 'Edited draft excerpt'),
    expectedAggregateVersion: 1,
    slug: 'edited-draft-'.$slugSuffix,
));
$bus->dispatch(new Init\Publication\Commands\PublishPublication(
    aggregateId: $publicationId,
    expectedAggregateVersion: 2,
));
$bus->dispatch(new Init\Publication\Commands\SavePublicationDraft(
    aggregateId: $publicationId,
    payload: publicationE2ePayload('Pending edit', 'Pending edit excerpt'),
    expectedAggregateVersion: 3,
    slug: 'pending-edit-'.$slugSuffix,
));

$publishedRevisionId = Illuminate\Support\Facades\DB::table(Init\Photon\VersionedState\EventStore::TABLE)
    ->where('aggregate_id', $publicationId)
    ->where('event_type', Init\Publication\Events\PublicationPublished::class)
    ->orderByDesc('recorded_at')
    ->orderByDesc('event_id')
    ->value('event_id');
$draftRevisionId = Illuminate\Support\Facades\DB::table(Init\Photon\VersionedState\EventStore::TABLE)
    ->where('aggregate_id', $publicationId)
    ->where('event_type', Init\Publication\Events\PublicationDraftSaved::class)
    ->orderBy('aggregate_version')
    ->value('event_id');

Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

Livewire\Livewire::test(Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory::class, ['record' => $publicationId])
    ->assertOk()
    ->assertSee('Draft Saved')
    ->assertSee('Published')
    ->assertTableActionVisible('restoreRevision', $publishedRevisionId)
    ->callTableAction('restoreRevision', $publishedRevisionId);

$afterHistoryRestore = Init\Publication\Models\Publication::query()->findOrFail($publicationId);
$restoredPublishedEvent = Illuminate\Support\Facades\DB::table(Init\Photon\VersionedState\EventStore::TABLE)
    ->where('aggregate_id', $publicationId)
    ->where('event_type', Init\Publication\Events\PublicationPublished::class)
    ->orderByDesc('recorded_at')
    ->orderByDesc('event_id')
    ->first(['aggregate_version', 'metadata']);
$restoredPublishedMetadata = json_decode((string) $restoredPublishedEvent?->metadata, true, flags: JSON_THROW_ON_ERROR);

$bus->dispatch(new Init\Publication\Commands\ArchivePublication(
    aggregateId: $publicationId,
    expectedAggregateVersion: 5,
));
$bus->dispatch(new Init\Publication\Commands\RestorePublication(
    aggregateId: $publicationId,
    expectedAggregateVersion: 6,
));

authenticatePublicationE2eActor($corrector);
$bus->dispatch(new Init\Publication\Commands\CorrectPublicationEvent(
    aggregateId: $publicationId,
    correctedEventId: (string) $draftRevisionId,
    replacementPayload: [
        'payload' => publicationE2ePayload('Corrected draft title', 'Corrected draft excerpt'),
    ],
    reason: 'Link the correction into revision history',
    expectedAggregateVersion: 7,
));

authenticatePublicationE2eActor($parallelEditor);
$bus->dispatch(new Init\Publication\Commands\SavePublicationDraft(
    aggregateId: $publicationId,
    payload: publicationE2ePayload('Parallel editor title', 'Parallel editor excerpt'),
    expectedAggregateVersion: 7,
    slug: 'parallel-editor-'.$slugSuffix,
));

$publication = Init\Publication\Models\Publication::query()->findOrFail($publicationId);
$correctionRow = Illuminate\Support\Facades\DB::table(Init\Photon\VersionedState\EventStore::TABLE)
    ->where('aggregate_id', $publicationId)
    ->where('event_type', Init\Publication\Events\PublicationCorrected::class)
    ->orderByDesc('recorded_at')
    ->orderByDesc('event_id')
    ->first(['aggregate_version', 'metadata']);
$saveAfterCorrection = Illuminate\Support\Facades\DB::table(Init\Photon\VersionedState\EventStore::TABLE)
    ->where('aggregate_id', $publicationId)
    ->where('event_type', Init\Publication\Events\PublicationDraftSaved::class)
    ->orderByDesc('recorded_at')
    ->orderByDesc('event_id')
    ->first(['aggregate_version']);
$correctionMetadata = json_decode((string) $correctionRow?->metadata, true, flags: JSON_THROW_ON_ERROR);

Livewire\Livewire::test(Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory::class, ['record' => $publicationId])
    ->assertOk()
    ->assertSee('Corrected')
    ->assertSee('Corrects')
    ->assertSeeHtml('href="#event-'.$draftRevisionId.'"');

echo json_encode([
    'restored_from' => $restoredPublishedMetadata['restored_from'] ?? null,
    'restored_version' => $restoredPublishedEvent?->aggregate_version,
    'after_restore_status' => $afterHistoryRestore->status->value,
    'after_restore_draft_payload' => $afterHistoryRestore->draft_payload,
    'after_restore_slug' => $afterHistoryRestore->slug,
    'expected_restored_slug' => 'edited-draft-'.$slugSuffix,
    'final_title' => $publication->draft_payload['locales']['en']['title'] ?? null,
    'final_excerpt' => $publication->draft_payload['locales']['en']['excerpt'] ?? null,
    'final_current_aggregate_version' => $publication->current_aggregate_version,
    'final_draft_aggregate_version' => $publication->draft_aggregate_version,
    'correction_version' => $correctionRow?->aggregate_version,
    'post_correction_save_version' => $saveAfterCorrection?->aggregate_version,
    'corrects_event_id' => $correctionMetadata['corrects_event_id'] ?? null,
    'draft_revision_id' => $draftRevisionId,
    'published_revision_id' => $publishedRevisionId,
], JSON_THROW_ON_ERROR);
PHP;

    $process = new Process([PHP_BINARY, '-r', $script], base_path(), [
        'APP_ENV' => 'testing',
    ]);
    $process->setTimeout(120);

    try {
        $process->mustRun();
    } finally {
        RefreshDatabaseState::$migrated = false;
    }

    /** @var array{
     *     restored_from: ?string,
     *     restored_version: int|null,
     *     after_restore_status: string,
     *     after_restore_draft_payload: mixed,
     *     after_restore_slug: ?string,
     *     expected_restored_slug: string,
     *     final_title: ?string,
     *     final_excerpt: ?string,
     *     final_current_aggregate_version: int|null,
     *     final_draft_aggregate_version: int|null,
     *     correction_version: int|null,
     *     post_correction_save_version: int|null,
     *     corrects_event_id: ?string,
     *     draft_revision_id: ?string,
     *     published_revision_id: ?string
     * } $result
     */
    $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect($result['published_revision_id'])->not->toBeNull()
        ->and($result['draft_revision_id'])->not->toBeNull()
        ->and($result['restored_from'])->toBe($result['published_revision_id'])
        ->and($result['restored_version'])->toBe(5)
        ->and($result['after_restore_status'])->toBe('published')
        ->and($result['after_restore_draft_payload'])->toBeNull()
        ->and($result['after_restore_slug'])->toBe($result['expected_restored_slug'])
        ->and($result['final_title'])->toBe('Parallel editor title')
        ->and($result['final_excerpt'])->toBe('Parallel editor excerpt')
        ->and($result['final_current_aggregate_version'])->toBe(7)
        ->and($result['final_draft_aggregate_version'])->toBe(8)
        ->and($result['correction_version'])->toBe(7)
        ->and($result['post_correction_save_version'])->toBe(8)
        ->and($result['corrects_event_id'])->toBe($result['draft_revision_id']);
});
