<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Init\Photon\Pages\Projectors\DocumentProjector;
use Symfony\Component\Process\Process;

function runReadYourWritesHttpScript(string $script): array
{
    $process = new Process([PHP_BINARY, '-r', $script], base_path(), [
        'APP_ENV' => 'testing',
    ]);
    $process->setTimeout(180);

    try {
        $process->mustRun();
    } finally {
        RefreshDatabaseState::$migrated = false;
    }

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

it('round-trips the page read-your-writes token across create save and resolve', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => true,
]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$updatedRoute = '/'.$routeSegment.'-team';
$staleRoute = '/'.$routeSegment.'-stale';

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'About Us',
    'route' => $routeSegment,
]);

$saved = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => '/'.$routeSegment,
    'document' => $created->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'About Team',
            'path' => $updatedRoute,
        ],
    ],
    'expectedAggregateVersion' => $created->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveToken = $saved->json('lastRecordedEventId');
$eventRow = DB::table('photon_events')
    ->where('event_id', $saveToken)
    ->first(['aggregate_id', 'aggregate_version']);

$currentAggregateVersion = (int) $eventRow->aggregate_version;
$pageKey = (string) $saved->json('page.key');

DB::table('photon_document_views')
    ->where('page_key', $pageKey)
    ->update([
        'route' => $staleRoute,
        'aggregate_version' => max(0, $currentAggregateVersion - 1),
        'updated_at' => now()->subMinute(),
    ]);

DB::table('photon_documents')
    ->where('document_key', $pageKey)
    ->update([
        'route' => $staleRoute,
        'updated_at' => now()->subMinute(),
    ]);

DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('event_id', $saveToken)
    ->update([
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'updated_at' => now(),
    ]);

$worker = new class($pageKey, $updatedRoute, $currentAggregateVersion) {
    public array $calls = [];

    public function __construct(
        private readonly string $pageKey,
        private readonly string $updatedRoute,
        private readonly int $aggregateVersion,
    ) {}

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        DB::table('photon_document_views')
            ->where('page_key', $this->pageKey)
            ->update([
                'route' => $this->updatedRoute,
                'aggregate_version' => $this->aggregateVersion,
                'updated_at' => now(),
            ]);

        DB::table('photon_documents')
            ->where('document_key', $this->pageKey)
            ->update([
                'route' => $this->updatedRoute,
                'updated_at' => now(),
            ]);

        DB::table('event_outbox')
            ->where('aggregate_id', $aggregateIds[0] ?? '')
            ->where('event_id', $untilEventId)
            ->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

        return 1;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($updatedRoute).'&lastRecordedEventId='.rawurlencode((string) $saveToken));

echo json_encode([
    'created_status' => $created->status(),
    'create_token' => $created->json('lastRecordedEventId'),
    'create_metadata_token' => $created->json('metadataBaseline.lastRecordedEventId'),
    'saved_status' => $saved->status(),
    'save_token' => $saveToken,
    'save_metadata_token' => $saved->json('metadataBaseline.lastRecordedEventId'),
    'saved_page_route' => $saved->json('page.route'),
    'saved_document_route' => $saved->json('document.route'),
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolve_metadata_token' => $resolved->json('metadataBaseline.lastRecordedEventId'),
    'resolved_page_route' => $resolved->json('page.route'),
    'resolved_document_route' => $resolved->json('document.route'),
    'expected_route' => $updatedRoute,
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{
     *     created_status:int,
     *     create_token:?string,
     *     create_metadata_token:?string,
     *     saved_status:int,
     *     save_token:?string,
     *     save_metadata_token:?string,
     *     saved_page_route:?string,
     *     saved_document_route:?string,
     *     resolve_status:int,
     *     resolve_token:?string,
     *     resolve_metadata_token:?string,
     *     resolved_page_route:?string,
     *     resolved_document_route:?string,
     *     expected_route:string,
     *     worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>
     * } $result
     */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['create_token'])->toBeString()->not->toBe('')
        ->and($result['create_metadata_token'])->toBe($result['create_token'])
        ->and($result['saved_status'])->toBe(200)
        ->and($result['save_token'])->toBeString()->not->toBe('')
        ->and($result['save_metadata_token'])->toBe($result['save_token'])
        ->and($result['saved_page_route'])->toBe($result['expected_route'])
        ->and($result['saved_document_route'])->toBe($result['expected_route'])
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBe($result['save_token'])
        ->and($result['resolve_metadata_token'])->toBe($result['save_token'])
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['resolved_document_route'])->toBe($result['expected_route'])
        ->and($result['worker_calls'])->toHaveCount(1)
        ->and($result['worker_calls'][0]['projectors'])->toBe([
            DocumentProjector::class,
        ])
        ->and($result['worker_calls'][0]['limit'])->toBe(100);
});

it('still honors a page token when its keyed metadata row is missing during catch-up', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-missing-token-row-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$updatedRoute = '/'.$routeSegment.'-team';
$staleRoute = '/'.$routeSegment.'-stale';

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Missing token row',
    'route' => $routeSegment,
]);

$saved = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => '/'.$routeSegment,
    'document' => $created->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Missing token row team',
            'path' => $updatedRoute,
        ],
    ],
    'expectedAggregateVersion' => $created->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveToken = (string) $saved->json('lastRecordedEventId');
$eventRow = DB::table('photon_events')
    ->where('event_id', $saveToken)
    ->first(['aggregate_id', 'aggregate_version']);
$pageKey = (string) $saved->json('page.key');

DB::table('photon_page_read_your_writes_tokens')
    ->where('event_id', $saveToken)
    ->delete();

DB::table('photon_document_views')
    ->where('page_key', $pageKey)
    ->update([
        'route' => $staleRoute,
        'aggregate_version' => max(0, (int) $eventRow->aggregate_version - 1),
        'updated_at' => now()->subMinute(),
    ]);

DB::table('photon_documents')
    ->where('document_key', $pageKey)
    ->update([
        'route' => $staleRoute,
        'updated_at' => now()->subMinute(),
    ]);

DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('event_id', $saveToken)
    ->update([
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'updated_at' => now(),
    ]);

$worker = new class($pageKey, $updatedRoute, (int) $eventRow->aggregate_version) {
    public array $calls = [];

    public function __construct(
        private readonly string $pageKey,
        private readonly string $updatedRoute,
        private readonly int $aggregateVersion,
    ) {}

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        DB::table('photon_document_views')
            ->where('page_key', $this->pageKey)
            ->update([
                'route' => $this->updatedRoute,
                'aggregate_version' => $this->aggregateVersion,
                'updated_at' => now(),
            ]);

        DB::table('photon_documents')
            ->where('document_key', $this->pageKey)
            ->update([
                'route' => $this->updatedRoute,
                'updated_at' => now(),
            ]);

        DB::table('event_outbox')
            ->where('aggregate_id', $aggregateIds[0] ?? '')
            ->where('event_id', $untilEventId)
            ->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

        return 1;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($updatedRoute).'&lastRecordedEventId='.rawurlencode($saveToken));

echo json_encode([
    'saved_status' => $saved->status(),
    'token_row_count' => DB::table('photon_page_read_your_writes_tokens')->where('event_id', $saveToken)->count(),
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolved_page_route' => $resolved->json('page.route'),
    'expected_route' => $updatedRoute,
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{saved_status:int, token_row_count:int, resolve_status:int, resolve_token:?string, resolved_page_route:?string, expected_route:string, worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['saved_status'])->toBe(200)
        ->and($result['token_row_count'])->toBe(0)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeString()->not->toBe('')
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['worker_calls'])->toHaveCount(1)
        ->and($result['worker_calls'][0]['projectors'])->toBe([
            DocumentProjector::class,
        ]);
});

it('rejects malformed read-your-writes tokens on resolve without a server error', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-invalid-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'About Us',
    'route' => $routeSegment,
]);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$routeSegment).'&lastRecordedEventId=bogus-token');

echo json_encode([
    'created_status' => $created->status(),
    'resolve_status' => $resolved->status(),
    'error_keys' => array_keys($resolved->json('errors') ?? []),
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_status:int, resolve_status:int, error_keys: array<int, string>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['resolve_status'])->toBe(422)
        ->and($result['error_keys'])->toContain('lastRecordedEventId');
});

it('returns the event-sourced save conflict envelope instead of crashing on stale page saves', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => true,
]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-conflict-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$updatedRoute = '/'.$routeSegment.'-latest';
$conflictRoute = '/'.$routeSegment.'-conflict';

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Conflict Page',
    'route' => $routeSegment,
]);

$staleExpectedAggregateVersion = (int) $created->json('metadataBaseline.expectedAggregateVersion');

$saved = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => '/'.$routeSegment,
    'document' => $created->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Conflict Page Latest',
            'path' => $updatedRoute,
        ],
    ],
    'expectedAggregateVersion' => $staleExpectedAggregateVersion,
]);

$conflict = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => $updatedRoute,
    'document' => $saved->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Conflict Page Stale',
            'path' => $conflictRoute,
        ],
    ],
    'expectedAggregateVersion' => $staleExpectedAggregateVersion,
]);

echo json_encode([
    'created_status' => $created->status(),
    'saved_status' => $saved->status(),
    'conflict_status' => $conflict->status(),
    'conflict_code' => $conflict->json('code'),
    'conflict_aggregate_type' => $conflict->json('aggregateType'),
    'conflict_expected_version' => $conflict->json('expectedAggregateVersion'),
    'conflict_actual_version' => $conflict->json('actualAggregateVersion'),
    'metadata_document_id' => $conflict->json('metadataBaseline.documentId'),
    'metadata_expected_version' => $conflict->json('metadataBaseline.expectedAggregateVersion'),
    'metadata_last_recorded_event_id' => $conflict->json('metadataBaseline.lastRecordedEventId'),
    'collaboration_presence_endpoint' => $conflict->json('collaboration.presenceEndpoint'),
    'current_document_id' => $conflict->json('currentDocument.id'),
    'current_document_route' => $conflict->json('currentDocument.route'),
    'current_document_name' => $conflict->json('currentDocument.name'),
    'attempted_conflict_route' => $conflictRoute,
    'saved_document_id' => $saved->json('document.id'),
    'saved_document_route' => $saved->json('document.route'),
    'saved_document_name' => $saved->json('document.name'),
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{
     *     created_status:int,
     *     saved_status:int,
     *     conflict_status:int,
     *     conflict_code:?string,
     *     conflict_aggregate_type:?string,
     *     conflict_expected_version:int,
     *     conflict_actual_version:int,
     *     metadata_document_id:?string,
     *     metadata_expected_version:int,
     *     metadata_last_recorded_event_id:mixed,
     *     collaboration_presence_endpoint:?string,
     *     current_document_id:?string,
     *     current_document_route:?string,
     *     current_document_name:?string,
     *     attempted_conflict_route:string,
     *     saved_document_id:?string,
     *     saved_document_route:?string,
     *     saved_document_name:?string
     * } $result
     */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['saved_status'])->toBe(200)
        ->and($result['conflict_status'])->toBe(409)
        ->and($result['conflict_code'])->toBe('photon_concurrency_conflict')
        ->and($result['conflict_aggregate_type'])->toBe('document')
        ->and($result['conflict_expected_version'])->toBeGreaterThanOrEqual(1)
        ->and($result['conflict_actual_version'])->toBeGreaterThan($result['conflict_expected_version'])
        ->and($result['metadata_document_id'])->toBeString()->not->toBe('')
        ->and($result['metadata_expected_version'])->toBe($result['conflict_actual_version'])
        ->and($result['metadata_last_recorded_event_id'])->toBeNull()
        ->and($result['collaboration_presence_endpoint'])->toBeString()->toContain('/api/photon/v1/pages/')
        ->and($result['current_document_id'])->toBe($result['saved_document_id'])
        ->and($result['current_document_route'])->toBe($result['saved_document_route'])
        ->and($result['current_document_route'])->not->toBe($result['attempted_conflict_route'])
        ->and($result['current_document_name'])->toBe($result['saved_document_name']);
});

it('ignores a token from another page on public resolve and avoids unrelated catch-up work', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => true,
]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function makeReadYourWritesPlainUser(): App\Models\User
{
    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();

    return $user;
}

$pageARoute = 'ryw-public-a-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$pageBRoute = 'ryw-public-b-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$createdA = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Page A',
    'route' => $pageARoute,
]);

$createdB = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Page B',
    'route' => $pageBRoute,
]);

$worker = new class {
    public array $calls = [];

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        return 0;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesPlainUser());

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$pageBRoute).'&lastRecordedEventId='.rawurlencode((string) $createdA->json('lastRecordedEventId')));

echo json_encode([
    'created_a_status' => $createdA->status(),
    'created_b_status' => $createdB->status(),
    'resolve_status' => $resolved->status(),
    'resolved_page_route' => $resolved->json('page.route'),
    'expected_route' => '/'.$pageBRoute,
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_a_status:int, created_b_status:int, resolve_status:int, resolved_page_route:?string, expected_route:string, resolve_token:?string, worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_a_status'])->toBe(201)
        ->and($result['created_b_status'])->toBe(201)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['resolve_token'])->toBeNull()
        ->and($result['worker_calls'])->toBe([]);
});

it('ignores default-workspace tokens when resolving a profile workspace page', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * @return array{profileId:string, branch:string, headRevisionId:string}
 */
function createReadYourWritesWorkspace(): array
{
    $actor = ['id' => 'ryw-workspace-test', 'type' => 'test', 'label' => 'Read Your Writes Workspace Test'];
    $manager = app(Init\Photon\Profiles\Services\WebsiteProfileManager::class);
    $created = $manager->createProfile(
        'Read Your Writes Workspace',
        Init\Photon\Profiles\Data\WebsiteProfileSource::fromArray(['type' => 'blank']),
        $actor,
    );
    $profileId = (string) $created['profile']['id'];

    $branch = $manager->createBranch(
        $profileId,
        'draft',
        is_string($created['revision']['id'] ?? null) ? $created['revision']['id'] : null,
        $actor,
    );

    return [
        'profileId' => $profileId,
        'branch' => 'draft',
        'headRevisionId' => (string) $branch['headRevisionId'],
    ];
}

$defaultRoute = 'ryw-default-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$workspaceRoute = 'ryw-workspace-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$defaultCreated = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Default Page',
    'route' => $defaultRoute,
]);

$workspace = createReadYourWritesWorkspace();

$workspaceCreated = $test->postJson('/api/photon/v1/pages', [
    'workspace' => $workspace,
    'expectedHeadRevisionId' => $workspace['headRevisionId'],
    'name' => 'Workspace Page',
    'route' => $workspaceRoute,
]);

$worker = new class {
    public array $calls = [];

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        return 0;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

$resolved = $test->getJson(
    '/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$workspaceRoute)
    .'&workspace[profileId]='.rawurlencode($workspace['profileId'])
    .'&workspace[branch]='.rawurlencode($workspace['branch'])
    .'&lastRecordedEventId='.rawurlencode((string) $defaultCreated->json('lastRecordedEventId'))
);

echo json_encode([
    'default_created_status' => $defaultCreated->status(),
    'workspace_created_status' => $workspaceCreated->status(),
    'resolve_status' => $resolved->status(),
    'workspace_profile_id' => $resolved->json('workspace.profileId'),
    'resolved_page_route' => $resolved->json('page.route'),
    'expected_route' => '/'.$workspaceRoute,
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{default_created_status:int, workspace_created_status:int, resolve_status:int, workspace_profile_id:?string, resolved_page_route:?string, expected_route:string, resolve_token:?string, worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['default_created_status'])->toBe(201)
        ->and($result['workspace_created_status'])->toBe(201)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['workspace_profile_id'])->toBeString()->not->toBe('')
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['resolve_token'])->toBeNull()
        ->and($result['worker_calls'])->toBe([]);
});

it('drains the full document backlog on resolve until the requested token is satisfied', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$baseRoute = 'ryw-backlog-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$routes = [
    '/'.$baseRoute,
    '/'.$baseRoute.'-one',
    '/'.$baseRoute.'-two',
    '/'.$baseRoute.'-three',
];

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Backlog Page',
    'route' => ltrim($routes[0], '/'),
]);

$saveOne = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => $routes[0],
    'document' => $created->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Backlog One',
            'path' => $routes[1],
        ],
    ],
    'expectedAggregateVersion' => $created->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveTwo = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => $routes[1],
    'document' => $saveOne->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Backlog Two',
            'path' => $routes[2],
        ],
    ],
    'expectedAggregateVersion' => $saveOne->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveThree = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => $routes[2],
    'document' => $saveTwo->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Backlog Three',
            'path' => $routes[3],
        ],
    ],
    'expectedAggregateVersion' => $saveTwo->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveToken = (string) $saveThree->json('lastRecordedEventId');
$eventRow = DB::table('photon_events')
    ->where('event_id', $saveToken)
    ->first(['aggregate_id', 'aggregate_version', 'append_order']);
$pageKey = (string) $saveThree->json('page.key');

$backlogRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->update([
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'updated_at' => now(),
    ]);

DB::table('photon_document_views')
    ->where('page_key', $pageKey)
    ->update([
        'route' => $routes[0],
        'aggregate_version' => (int) $created->json('metadataBaseline.expectedAggregateVersion'),
        'updated_at' => now()->subMinute(),
    ]);

DB::table('photon_documents')
    ->where('document_key', $pageKey)
    ->update([
        'route' => $routes[0],
        'document' => json_encode([
            ...((array) ($created->json('document') ?? [])),
            'route' => $routes[0],
        ], JSON_THROW_ON_ERROR),
        'updated_at' => now()->subMinute(),
    ]);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($routes[3]).'&lastRecordedEventId='.rawurlencode($saveToken));

$processedRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNotNull('processed_at')
    ->count();

$pendingRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

$projected = DB::table('photon_document_views')
    ->where('page_key', $pageKey)
    ->first(['route', 'aggregate_version']);

echo json_encode([
    'created_status' => $created->status(),
    'save_one_status' => $saveOne->status(),
    'save_two_status' => $saveTwo->status(),
    'save_three_status' => $saveThree->status(),
    'backlog_rows' => $backlogRows,
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'processed_rows' => $processedRows,
    'pending_rows' => $pendingRows,
    'projected_route' => is_string($projected->route ?? null) ? (string) $projected->route : null,
    'projected_version' => is_numeric($projected->aggregate_version ?? null) ? (int) $projected->aggregate_version : null,
    'final_route' => $routes[3],
    'final_version' => (int) $eventRow->aggregate_version,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_status:int, save_one_status:int, save_two_status:int, save_three_status:int, backlog_rows:int, resolve_status:int, resolve_token:?string, processed_rows:int, pending_rows:int, projected_route:?string, projected_version:?int, final_route:string, final_version:int} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['save_one_status'])->toBe(200)
        ->and($result['save_two_status'])->toBe(200)
        ->and($result['save_three_status'])->toBe(200)
        ->and($result['backlog_rows'])->toBeGreaterThan(2)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeString()->not->toBe('')
        ->and($result['processed_rows'])->toBe($result['backlog_rows'])
        ->and($result['pending_rows'])->toBe(0)
        ->and($result['projected_route'])->toBe($result['final_route'])
        ->and($result['projected_version'])->toBe($result['final_version']);
});

it('honors document body tokens for the same page and rehydrates the body projection through resolve catch-up', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-body-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$route = '/'.$routeSegment;

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Body page',
    'route' => $routeSegment,
]);

$pageKey = (string) $created->json('page.key');
$view = Init\Photon\Pages\Views\DocumentView::query()->where('page_key', $pageKey)->firstOrFail();
$bodyAggregateId = (string) $view->body_aggregate_id;
$snapshotter = app(Init\Photon\Pages\Crdt\YDocSnapshotter::class);
$snapshotV1 = $snapshotter->encodeBlocks([[
    'id' => 'hero',
    'module' => 'marketing-demo',
    'type' => 'hero-spotlight',
    'props' => ['title' => 'Snapshot v1'],
]]);
$snapshotV2 = $snapshotter->encodeBlocks([[
    'id' => 'hero',
    'module' => 'marketing-demo',
    'type' => 'hero-spotlight',
    'props' => ['title' => 'Snapshot v2'],
]]);

$eventStore = app(Init\Photon\VersionedState\EventStore::class);
$blobStore = app(Init\Photon\Pages\Crdt\YDocBlobStore::class);
$descriptorV1 = $blobStore->persistBackfilledAggregateSnapshot($bodyAggregateId, (string) Illuminate\Support\Str::uuid7(), $snapshotV1);
$eventStore->append(
    Init\Photon\Pages\Events\DocumentBodyApplied::forLocale(
        'en',
        $descriptorV1->snapshotUrl,
        $descriptorV1->sizeBytes,
        $descriptorV1->checksum,
    ),
    Init\Photon\Pages\Aggregates\DocumentBody::TYPE,
    $bodyAggregateId,
    null,
);

$bodyView = Init\Photon\Pages\Views\DocumentBodyView::query()->findOrFail($bodyAggregateId);
$staleSnapshots = (array) ($bodyView->locale_snapshots ?? []);

$saveToken = (string) Illuminate\Support\Str::uuid7();
$descriptorV2 = $blobStore->persistBackfilledAggregateSnapshot($bodyAggregateId, $saveToken, $snapshotV2);
$eventStore->append(
    Init\Photon\Pages\Events\DocumentBodyApplied::forLocale(
        'en',
        $descriptorV2->snapshotUrl,
        $descriptorV2->sizeBytes,
        $descriptorV2->checksum,
        eventId: $saveToken,
    ),
    Init\Photon\Pages\Aggregates\DocumentBody::TYPE,
    $bodyAggregateId,
    null,
);

$eventRow = DB::table('photon_events')
    ->where('event_id', $saveToken)
    ->first(['aggregate_type', 'aggregate_id', 'append_order']);

$backlogRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->update([
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'updated_at' => now(),
    ]);

DB::table('photon_document_body_views')
    ->where('id', $bodyAggregateId)
    ->update([
        'locale_snapshots' => json_encode($staleSnapshots, JSON_THROW_ON_ERROR),
        'updated_at' => now()->subMinute(),
    ]);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($route).'&lastRecordedEventId='.rawurlencode($saveToken));

$processedRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNotNull('processed_at')
    ->count();

$pendingRows = DB::table('event_outbox')
    ->where('projector', Init\Photon\Pages\Projectors\DocumentProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

echo json_encode([
    'created_status' => $created->status(),
    'saved_status' => 200,
    'token_aggregate_type' => is_string($eventRow->aggregate_type ?? null) ? (string) $eventRow->aggregate_type : null,
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolved_title' => $resolved->json('document.blocks.0.props.title'),
    'processed_rows' => $processedRows,
    'pending_rows' => $pendingRows,
    'backlog_rows' => $backlogRows,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_status:int, saved_status:int, token_aggregate_type:?string, resolve_status:int, resolve_token:?string, resolved_title:?string, processed_rows:int, pending_rows:int, backlog_rows:int} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['saved_status'])->toBe(200)
        ->and($result['token_aggregate_type'])->toBe('document_body')
        ->and($result['backlog_rows'])->toBeGreaterThan(0)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeString()->not->toBe('')
        ->and($result['resolved_title'])->toBe('Snapshot v2')
        ->and($result['processed_rows'])->toBe($result['backlog_rows'])
        ->and($result['pending_rows'])->toBe(0);
});

it('does not honor a stale document body token for a page that only gained that body through a later rebind', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function makeReadYourWritesPlainUser(): App\Models\User
{
    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();

    return $user;
}

$routeSegmentA = 'ryw-body-a-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$routeSegmentB = 'ryw-body-b-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$routeA = '/'.$routeSegmentA;
$routeB = '/'.$routeSegmentB;

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$createdA = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Body A',
    'route' => $routeSegmentA,
]);

$createdB = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Body B',
    'route' => $routeSegmentB,
]);

$viewA = Init\Photon\Pages\Views\DocumentView::query()->where('page_key', (string) $createdA->json('page.key'))->firstOrFail();
$viewB = Init\Photon\Pages\Views\DocumentView::query()->where('page_key', (string) $createdB->json('page.key'))->firstOrFail();
$snapshot = app(Init\Photon\Pages\Crdt\YDocSnapshotter::class)->encodeBlocks([[
    'id' => 'hero',
    'module' => 'marketing-demo',
    'type' => 'hero-spotlight',
    'props' => ['title' => 'Body A'],
]]);
$tokenA = (string) Illuminate\Support\Str::uuid7();
$descriptor = app(Init\Photon\Pages\Crdt\YDocBlobStore::class)
    ->persistBackfilledAggregateSnapshot((string) $viewA->body_aggregate_id, $tokenA, $snapshot);
app(Init\Photon\VersionedState\EventStore::class)->append(
    Init\Photon\Pages\Events\DocumentBodyApplied::forLocale(
        'en',
        $descriptor->snapshotUrl,
        $descriptor->sizeBytes,
        $descriptor->checksum,
        eventId: $tokenA,
    ),
    Init\Photon\Pages\Aggregates\DocumentBody::TYPE,
    (string) $viewA->body_aggregate_id,
    null,
);

$tokenEvent = DB::table('photon_events')
    ->where('event_id', $tokenA)
    ->first(['aggregate_type']);

app(Init\Photon\VersionedState\EventStore::class)->append(
    new Init\Photon\Pages\Events\DocumentBodyRebound(
        (string) $viewB->body_ref_id,
        (string) $viewA->body_aggregate_id,
    ),
    Init\Photon\Pages\Aggregates\Document::TYPE,
    (string) $viewB->id,
    (int) $viewB->aggregate_version,
);

$worker = new class {
    public array $calls = [];

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        return 0;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesPlainUser());

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($routeB).'&lastRecordedEventId='.rawurlencode($tokenA));

echo json_encode([
    'created_a_status' => $createdA->status(),
    'created_b_status' => $createdB->status(),
    'token_aggregate_type' => is_string($tokenEvent->aggregate_type ?? null) ? (string) $tokenEvent->aggregate_type : null,
    'rebound_body_aggregate_id' => Init\Photon\Pages\Views\DocumentView::query()->findOrFail((string) $viewB->id)->body_aggregate_id,
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolved_page_route' => $resolved->json('page.route'),
    'expected_route' => $routeB,
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_a_status:int, created_b_status:int, token_aggregate_type:?string, rebound_body_aggregate_id:?string, resolve_status:int, resolve_token:?string, resolved_page_route:?string, expected_route:string, worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_a_status'])->toBe(201)
        ->and($result['created_b_status'])->toBe(201)
        ->and($result['token_aggregate_type'])->toBe('document_body')
        ->and($result['rebound_body_aggregate_id'])->toBeString()->not->toBe('')
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeNull()
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['worker_calls'])->toBe([]);
});

it('ignores a stale rebound body token when its keyed row is missing', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function makeReadYourWritesPlainUser(): App\Models\User
{
    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();

    return $user;
}

$routeSegmentA = 'ryw-missing-body-row-a-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$routeSegmentB = 'ryw-missing-body-row-b-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$routeA = '/'.$routeSegmentA;
$routeB = '/'.$routeSegmentB;

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$createdA = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Missing body row A',
    'route' => $routeSegmentA,
]);

$createdB = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Missing body row B',
    'route' => $routeSegmentB,
]);

$viewA = Init\Photon\Pages\Views\DocumentView::query()->where('page_key', (string) $createdA->json('page.key'))->firstOrFail();
$viewB = Init\Photon\Pages\Views\DocumentView::query()->where('page_key', (string) $createdB->json('page.key'))->firstOrFail();
$snapshot = app(Init\Photon\Pages\Crdt\YDocSnapshotter::class)->encodeBlocks([[
    'id' => 'hero',
    'module' => 'marketing-demo',
    'type' => 'hero-spotlight',
    'props' => ['title' => 'Missing row body A'],
]]);
$tokenA = (string) Illuminate\Support\Str::uuid7();
$descriptor = app(Init\Photon\Pages\Crdt\YDocBlobStore::class)
    ->persistBackfilledAggregateSnapshot((string) $viewA->body_aggregate_id, $tokenA, $snapshot);
app(Init\Photon\VersionedState\EventStore::class)->append(
    Init\Photon\Pages\Events\DocumentBodyApplied::forLocale(
        'en',
        $descriptor->snapshotUrl,
        $descriptor->sizeBytes,
        $descriptor->checksum,
        eventId: $tokenA,
    ),
    Init\Photon\Pages\Aggregates\DocumentBody::TYPE,
    (string) $viewA->body_aggregate_id,
    null,
);

app(Init\Photon\VersionedState\EventStore::class)->append(
    new Init\Photon\Pages\Events\DocumentBodyRebound(
        (string) $viewB->body_ref_id,
        (string) $viewA->body_aggregate_id,
    ),
    Init\Photon\Pages\Aggregates\Document::TYPE,
    (string) $viewB->id,
    (int) $viewB->aggregate_version,
);

DB::table('photon_page_read_your_writes_tokens')
    ->where('event_id', $tokenA)
    ->delete();

$worker = new class {
    public array $calls = [];

    public function runForProjectors(
        array $projectors,
        ?string $untilEventId = null,
        int $limit = 100,
        array $aggregateIds = [],
    ): int {
        $this->calls[] = [
            'projectors' => $projectors,
            'untilEventId' => $untilEventId,
            'limit' => $limit,
            'aggregateIds' => $aggregateIds,
        ];

        return 0;
    }
};

app()->instance(Init\Photon\VersionedState\Async\OutboxWorker::class, $worker);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesPlainUser());

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode($routeB).'&lastRecordedEventId='.rawurlencode($tokenA));

echo json_encode([
    'token_row_count' => DB::table('photon_page_read_your_writes_tokens')->where('event_id', $tokenA)->count(),
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolved_page_route' => $resolved->json('page.route'),
    'expected_route' => $routeB,
    'worker_calls' => $worker->calls,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{token_row_count:int, resolve_status:int, resolve_token:?string, resolved_page_route:?string, expected_route:string, worker_calls: array<int, array{projectors: array<int, string>, untilEventId: ?string, limit: int, aggregateIds: array<int, string>}>} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['token_row_count'])->toBe(0)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeNull()
        ->and($result['resolved_page_route'])->toBe($result['expected_route'])
        ->and($result['worker_calls'])->toBe([]);
});

it('honors shared settings tokens across page resolves and catches up stale settings projections', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function makeReadYourWritesPlainUser(): App\Models\User
{
    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();

    return $user;
}

$pageARoute = 'ryw-settings-a-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));
$pageBRoute = 'ryw-settings-b-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => false,
    'photon-filament.read_your_writes.max_attempts' => 1,
    'photon-filament.read_your_writes.delay_us' => 0,
]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$createdA = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Settings A',
    'route' => $pageARoute,
]);

$createdB = $test->postJson('/api/photon/v1/pages', [
    'name' => 'Settings B',
    'route' => $pageBRoute,
]);

$saved = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $createdA->json('page.key')), [
    'path' => '/'.$pageARoute,
    'document' => $createdA->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'Settings A',
            'path' => '/'.$pageARoute,
        ],
    ],
    'site' => [
        'settings' => [
            'design' => [
                'backgroundColor' => '#081321',
            ],
        ],
    ],
    'expectedAggregateVersion' => $createdA->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveToken = (string) $saved->json('lastRecordedEventId');
$eventRow = DB::table('photon_events')
    ->where('event_id', $saveToken)
    ->first(['aggregate_type', 'aggregate_id', 'aggregate_version', 'append_order']);

$backlogRows = DB::table('event_outbox')
    ->where('projector', Init\Settings\Projectors\SettingsProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

DB::table('event_outbox')
    ->where('projector', Init\Settings\Projectors\SettingsProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->update([
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'updated_at' => now(),
    ]);

DB::table('settings_views')
    ->where('id', Init\Settings\Aggregates\Settings::DEFAULT_ID)
    ->update([
        'payload' => json_encode(['design' => ['backgroundColor' => '#000000']], JSON_THROW_ON_ERROR),
        'current_aggregate_version' => max(0, (int) $eventRow->aggregate_version - 1),
        'updated_at' => now()->subMinute(),
    ]);

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesPlainUser());

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$pageBRoute).'&lastRecordedEventId='.rawurlencode($saveToken));

$processedRows = DB::table('event_outbox')
    ->where('projector', Init\Settings\Projectors\SettingsProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNotNull('processed_at')
    ->count();

$pendingRows = DB::table('event_outbox')
    ->where('projector', Init\Settings\Projectors\SettingsProjector::class)
    ->where('aggregate_id', (string) $eventRow->aggregate_id)
    ->where('append_order', '<=', (int) $eventRow->append_order)
    ->whereNull('processed_at')
    ->count();

echo json_encode([
    'created_a_status' => $createdA->status(),
    'created_b_status' => $createdB->status(),
    'saved_status' => $saved->status(),
    'token_aggregate_type' => is_string($eventRow->aggregate_type ?? null) ? (string) $eventRow->aggregate_type : null,
    'backlog_rows' => $backlogRows,
    'resolve_status' => $resolved->status(),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
    'resolved_background_color' => $resolved->json('site.settings.design.backgroundColor'),
    'processed_rows' => $processedRows,
    'pending_rows' => $pendingRows,
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_a_status:int, created_b_status:int, saved_status:int, token_aggregate_type:?string, backlog_rows:int, resolve_status:int, resolve_token:?string, resolved_background_color:?string, processed_rows:int, pending_rows:int} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_a_status'])->toBe(201)
        ->and($result['created_b_status'])->toBe(201)
        ->and($result['saved_status'])->toBe(200)
        ->and($result['token_aggregate_type'])->toBe('settings')
        ->and($result['backlog_rows'])->toBeGreaterThan(0)
        ->and($result['resolve_status'])->toBe(200)
        ->and($result['resolve_token'])->toBeString()->not->toBe('')
        ->and($result['resolved_background_color'])->toBe('#081321')
        ->and($result['processed_rows'])->toBe($result['backlog_rows'])
        ->and($result['pending_rows'])->toBe(0);
});

it('returns a controlled failure when the read barrier stays unsatisfied after catch-up', function (): void {
    $script = <<<'PHP'
require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'queue.default' => 'sync',
    'photon.versioned_state.async.dispatch_drain_job' => true,
]);

function makeReadYourWritesAdminUser(): App\Models\User
{
    Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    /** @var App\Models\User $user */
    $user = Database\Factories\UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

$routeSegment = 'ryw-unsatisfied-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8));

$test = new class('runFlow') extends Tests\TestCase
{
    public function runTest(): void {}

    public function bootCase(): void
    {
        $this->setUp();
    }
};

$test->bootCase();

Laravel\Sanctum\Sanctum::actingAs(makeReadYourWritesAdminUser());

$created = $test->postJson('/api/photon/v1/pages', [
    'name' => 'About Us',
    'route' => $routeSegment,
]);

$saved = $test->putJson('/api/photon/v1/pages/'.rawurlencode((string) $created->json('page.key')), [
    'path' => '/'.$routeSegment,
    'document' => $created->json('document'),
    'resources' => [],
    'pageSettings' => [
        'page' => [
            'name' => 'About Team',
            'path' => '/'.$routeSegment.'-team',
        ],
    ],
    'expectedAggregateVersion' => $created->json('metadataBaseline.expectedAggregateVersion'),
]);

$saveToken = $saved->json('lastRecordedEventId');

$barrier = new class implements \Init\Photon\VersionedState\Async\ReadBarrier {
    public int $catchUps = 0;

    public function surface(): string
    {
        return \Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE;
    }

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        return false;
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void
    {
        $this->catchUps++;
    }
};

$registry = new \Init\Photon\VersionedState\Async\ReadBarrierRegistry();
$registry->register($barrier);

app()->instance(\Init\Photon\VersionedState\Async\ReadBarrierRegistry::class, $registry);
app()->forgetInstance(\Init\Photon\VersionedState\Async\ReadYourWritesGuard::class);

$resolved = $test->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$routeSegment.'-team').'&lastRecordedEventId='.rawurlencode((string) $saveToken));

echo json_encode([
    'created_status' => $created->status(),
    'saved_status' => $saved->status(),
    'resolve_status' => $resolved->status(),
    'save_token' => $saveToken,
    'barrier_catch_ups' => $barrier->catchUps,
    'resolve_code' => $resolved->json('code'),
    'resolve_token' => $resolved->json('lastRecordedEventId'),
], JSON_THROW_ON_ERROR);
PHP;

    /** @var array{created_status:int, saved_status:int, resolve_status:int, save_token:?string, barrier_catch_ups:int, resolve_code:?string, resolve_token:?string} $result */
    $result = runReadYourWritesHttpScript($script);

    expect($result['created_status'])->toBe(201)
        ->and($result['saved_status'])->toBe(200)
        ->and($result['save_token'])->toBeString()->not->toBe('')
        ->and($result['barrier_catch_ups'])->toBe(1)
        ->and($result['resolve_status'])->toBe(409)
        ->and($result['resolve_code'])->toBe('read_your_writes_unsatisfied')
        ->and($result['resolve_token'])->toBe($result['save_token']);
});
