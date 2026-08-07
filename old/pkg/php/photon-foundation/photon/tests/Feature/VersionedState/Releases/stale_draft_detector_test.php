<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Filament\Releases\HandlesThreeWayMergeSubmission;
use Init\Photon\Filament\Releases\ThreeWayMergeUI;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\DraftMergeResult;
use Init\Photon\VersionedState\Releases\DraftMergeSurface;
use Init\Photon\VersionedState\Releases\DraftMergeSurfaceProvider;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftResolution;

it('resolves disjoint changes as auto rebase and strict registrations as manual rebase', function (): void {
    ensureDraftArticlesTable();
    app('db')->table('articles')->where('id', 'article-1')->delete();
    app('db')->table('articles')->insert([
        'id' => 'article-1',
        'draft_payload' => json_encode(['title' => 'Draft'], JSON_THROW_ON_ERROR),
        'draft_aggregate_version' => 4,
        'draft_base_event_id' => 'base-event-1',
        'draft_stale_since' => now('UTC')->toDateTimeString(),
    ]);

    $registry = new DraftAwareProjectionRegistry;
    $registry->register(new DraftAwareProjectionRegistration(
        aggregateType: 'article',
        projectionClass: Model::class,
        table: 'articles',
        mergeSurfaceProvider: StaleDraftDetectorFakeProvider::class,
    ));
    $strictRegistry = new DraftAwareProjectionRegistry;
    $strictRegistry->register(new DraftAwareProjectionRegistration(
        aggregateType: 'article',
        projectionClass: Model::class,
        table: 'articles',
        mergeSurfaceProvider: StaleDraftDetectorFakeProvider::class,
        draftLockOnReleaseConflict: true,
    ));

    app()->instance(StaleDraftDetectorFakeProvider::class, new StaleDraftDetectorFakeProvider(
        new DraftMergeSurface(
            aggregateType: 'article',
            aggregateId: 'article-1',
            releaseId: 'release-1',
            draftBaseEventId: 'base',
            currentEventId: 'current',
            base: ['slug' => 'base', 'en' => ['title' => 'Base', 'excerpt' => 'Base']],
            current: ['slug' => 'base', 'en' => ['title' => 'Live', 'excerpt' => 'Base']],
            draft: ['slug' => 'base', 'en' => ['title' => 'Base', 'excerpt' => 'Draft']],
            draftChangedPaths: ['en.excerpt'],
            releasedChangedPaths: ['en.title'],
        ),
    ));

    $detector = new StaleDraftDetector($registry, app(), app(EventStore::class), app('db')->connection());
    $resolution = $detector->resolve('article', 'article-1', 'release-1');

    expect($resolution->mode)->toBe(StaleDraftResolution::MODE_AUTO_REBASE);

    $strictResolution = (new StaleDraftDetector(
        $strictRegistry,
        app(),
        app(EventStore::class),
        app('db')->connection(),
    ))->resolve('article', 'article-1', 'release-1');

    expect($strictResolution->mode)->toBe(StaleDraftResolution::MODE_MANUAL_REBASE_REQUIRED);
});

it('stores three-way merge state on the component and preserves submitted payloads', function (): void {
    $component = new class
    {
        public array $photonThreeWayMergeState = [];
        public array $photonEventSourcedFormState = [
            'expected_aggregate_versions' => [
                'default' => [
                    'expected_aggregate_version' => 7,
                ],
            ],
        ];
    };
    $record = new class extends Model
    {
        protected $table = 'merge_records';

        public $incrementing = false;

        protected $guarded = [];
    };
    $record->forceFill(['id' => 'merge-1']);

    $resolution = new StaleDraftResolution(
        mode: StaleDraftResolution::MODE_MERGE_REQUIRED,
        aggregateType: 'article',
        aggregateId: 'merge-1',
        releaseId: 'release-1',
        surface: new DraftMergeSurface(
            aggregateType: 'article',
            aggregateId: 'merge-1',
            releaseId: 'release-1',
            draftBaseEventId: 'base',
            currentEventId: 'current',
            base: ['slug' => 'base'],
            current: ['slug' => 'live'],
            draft: ['slug' => 'draft'],
            draftChangedPaths: ['slug'],
            releasedChangedPaths: ['slug'],
        ),
        draftChangedPaths: ['slug'],
        releasedChangedPaths: ['slug'],
    );

    $session = app(ThreeWayMergeUI::class)->open(
        component: $component,
        record: $record,
        resolution: $resolution,
        submittedData: ['slug' => 'draft'],
        submittedActionData: ['confirm' => true],
    );

    expect($session->resolution->mode)->toBe(StaleDraftResolution::MODE_MERGE_REQUIRED)
        ->and($component->photonThreeWayMergeState['aggregate_id'] ?? null)->toBe('merge-1')
        ->and($component->photonThreeWayMergeState['expected_aggregate_version'] ?? null)->toBe(7)
        ->and($component->photonThreeWayMergeState['submitted_data']['slug'] ?? null)->toBe('draft')
        ->and($component->photonThreeWayMergeState['submitted_action_data']['confirm'] ?? null)->toBeTrue();
});

it('submits and closes three-way merge state through the shared session contract', function (): void {
    $component = new class implements HandlesThreeWayMergeSubmission
    {
        public array $photonThreeWayMergeState = [];

        /** @var array<string, string>|null */
        public ?array $submittedSelections = null;

        /** @var array<string, mixed>|null */
        public ?array $submittedState = null;

        public function submitThreeWayMerge(array $fieldSelections, array $state): void
        {
            $this->submittedSelections = $fieldSelections;
            $this->submittedState = $state;
            $this->photonThreeWayMergeState = [];
        }
    };
    $record = new class extends Model
    {
        protected $table = 'merge_records';

        public $incrementing = false;

        protected $guarded = [];
    };
    $record->forceFill(['id' => 'merge-2']);
    $resolution = new StaleDraftResolution(
        mode: StaleDraftResolution::MODE_MERGE_REQUIRED,
        aggregateType: 'article',
        aggregateId: 'merge-2',
        releaseId: 'release-2',
        surface: new DraftMergeSurface(
            aggregateType: 'article',
            aggregateId: 'merge-2',
            releaseId: 'release-2',
            draftBaseEventId: 'base',
            currentEventId: 'current',
            base: ['slug' => 'base'],
            current: ['slug' => 'live'],
            draft: ['slug' => 'draft'],
            draftChangedPaths: ['slug'],
            releasedChangedPaths: ['slug'],
        ),
        draftChangedPaths: ['slug'],
        releasedChangedPaths: ['slug'],
    );

    $session = app(ThreeWayMergeUI::class)->open(
        component: $component,
        record: $record,
        resolution: $resolution,
        submittedData: ['slug' => 'draft'],
        submittedActionData: ['confirm' => true],
    );

    $session->submit(['slug' => 'draft']);

    expect($component->submittedSelections)->toBe(['slug' => 'draft'])
        ->and($component->submittedState['aggregate_id'] ?? null)->toBe('merge-2')
        ->and($component->photonThreeWayMergeState)->toBe([]);
});

it('marks active draft projections stale even when no merge provider is registered', function (): void {
    ensureDraftArticlesTable();
    app('db')->table('articles')->where('id', 'article-1')->delete();

    app('db')->table(EventStore::TABLE)->insert([
        'event_id' => '00000000-0000-0000-0000-000000000001',
        'aggregate_type' => 'article',
        'aggregate_id' => 'article-1',
        'event_type' => 'seed.event',
        'payload' => json_encode(['seed' => true], JSON_THROW_ON_ERROR),
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'aggregate_version' => 4,
        'bumps_aggregate_version' => true,
        'schema_version' => 1,
        'release_id' => null,
        'recorded_at' => now('UTC')->toDateTimeString(),
        'effective_at' => now('UTC')->toDateTimeString(),
    ]);

    app('db')->table('articles')->insert([
        'id' => 'article-1',
        'draft_payload' => json_encode(['title' => 'Draft'], JSON_THROW_ON_ERROR),
        'draft_aggregate_version' => 4,
        'draft_base_event_id' => 'base-event-1',
        'draft_stale_since' => null,
    ]);

    $registry = new DraftAwareProjectionRegistry;
    $registry->register(new DraftAwareProjectionRegistration(
        aggregateType: 'article',
        projectionClass: Model::class,
        table: 'articles',
    ));

    $detector = new StaleDraftDetector($registry, app(), app(EventStore::class), app('db')->connection());
    $detector->markReleaseImpact('release-1', [
        \Init\Photon\VersionedState\Releases\ReleasedAggregate::from('article', 'article-1'),
    ]);

    $staleEventCount = app('db')->table(EventStore::TABLE)
        ->where('aggregate_type', 'article')
        ->where('aggregate_id', 'article-1')
        ->where('event_type', DraftMarkedStale::class)
        ->count();

    expect($staleEventCount)->toBe(1);
});

it('does not rewrite an existing aggregate lock row when serializing stale drafts', function (): void {
    $aggregateId = '00000000-0000-0000-0000-000000000021';
    $baseEventId = '00000000-0000-0000-0000-000000000022';

    ensureDraftArticlesTable();
    app('db')->table('articles')->where('id', $aggregateId)->delete();
    app('db')->table('photon_draft_aggregate_locks')->where('aggregate_type', 'article')->where('aggregate_id', $aggregateId)->delete();
    app('db')->table(EventStore::TABLE)->where('aggregate_type', 'article')->where('aggregate_id', $aggregateId)->delete();
    app('db')->table('photon_event_write_guards')->where('guard_aggregate_type', 'article')->where('guard_aggregate_id', $aggregateId)->delete();

    app('db')->table(EventStore::TABLE)->insert([
        'event_id' => '00000000-0000-0000-0000-000000000011',
        'append_order' => 1,
        'aggregate_type' => 'article',
        'aggregate_id' => $aggregateId,
        'event_type' => 'seed.event',
        'payload' => json_encode(['seed' => true], JSON_THROW_ON_ERROR),
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'aggregate_version' => 4,
        'bumps_aggregate_version' => true,
        'schema_version' => 1,
        'release_id' => null,
        'recorded_at' => now('UTC')->toDateTimeString(),
        'effective_at' => now('UTC')->toDateTimeString(),
    ]);

    app('db')->table('photon_event_write_guards')->insert([
        'event_id' => '00000000-0000-0000-0000-000000000011',
        'append_order' => 1,
        'bumps_aggregate_version' => true,
        'guard_aggregate_type' => 'article',
        'guard_aggregate_id' => $aggregateId,
        'guard_aggregate_version' => 4,
        'created_at' => now('UTC')->toDateTimeString(),
        'updated_at' => now('UTC')->toDateTimeString(),
    ]);

    app('db')->table('articles')->insert([
        'id' => $aggregateId,
        'draft_payload' => json_encode(['title' => 'Draft'], JSON_THROW_ON_ERROR),
        'draft_aggregate_version' => 4,
        'draft_base_event_id' => $baseEventId,
        'draft_stale_since' => null,
    ]);

    app('db')->table('photon_draft_aggregate_locks')->insert([
        'aggregate_type' => 'article',
        'aggregate_id' => $aggregateId,
        'created_at' => '2000-01-01 00:00:00',
        'updated_at' => '2000-01-01 00:00:00',
    ]);

    $registry = new DraftAwareProjectionRegistry;
    $registry->register(new DraftAwareProjectionRegistration(
        aggregateType: 'article',
        projectionClass: Model::class,
        table: 'articles',
    ));

    $detector = new StaleDraftDetector($registry, app(), app(EventStore::class), app('db')->connection());
    app('db')->transaction(function () use ($detector, $aggregateId): void {
        $detector->markReleaseImpact('release-1', [
            \Init\Photon\VersionedState\Releases\ReleasedAggregate::from('article', $aggregateId),
        ]);
    });

    $lockRow = app('db')->table('photon_draft_aggregate_locks')
        ->where('aggregate_type', 'article')
        ->where('aggregate_id', $aggregateId)
        ->first();

    expect($lockRow)->not->toBeNull()
        ->and($lockRow->updated_at)->toBe('2000-01-01 00:00:00');
});

function ensureDraftArticlesTable(): void
{
    if (! Schema::hasTable('articles')) {
        Schema::create('articles', function ($table): void {
            $table->uuid('id')->primary();
            $table->json('draft_payload')->nullable();
            $table->unsignedBigInteger('draft_aggregate_version')->nullable();
            $table->uuid('draft_base_event_id')->nullable();
            $table->timestamp('draft_stale_since')->nullable();
        });
    }
}

final class StaleDraftDetectorFakeProvider implements DraftMergeSurfaceProvider
{
    public function __construct(
        private readonly DraftMergeSurface $surface,
    ) {}

    public function surface(string $aggregateId, ?string $releaseId = null): ?DraftMergeSurface
    {
        return $this->surface;
    }

    public function autoRebase(DraftMergeSurface $surface): DraftMergeResult
    {
        return new DraftMergeResult(
            aggregateId: $surface->aggregateId,
            slug: 'rebased',
            draftPayload: ['title' => 'Rebased'],
            rebasedToEventId: $surface->currentEventId,
            draftChangedPaths: $surface->draftChangedPaths,
            releasedChangedPaths: $surface->releasedChangedPaths,
        );
    }

    public function resolveManual(DraftMergeSurface $surface, array $fieldSelections): DraftMergeResult
    {
        return new DraftMergeResult(
            aggregateId: $surface->aggregateId,
            slug: 'resolved',
            draftPayload: ['title' => 'Resolved'],
            rebasedToEventId: $surface->currentEventId,
            draftChangedPaths: $surface->draftChangedPaths,
            releasedChangedPaths: $surface->releasedChangedPaths,
            fieldSelections: $fieldSelections,
        );
    }
}
