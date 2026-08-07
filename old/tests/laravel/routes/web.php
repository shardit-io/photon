<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     Log::info('Home page visited', ['attr1' => 'value1', 'attr2' => 'value2']);
//     return view('welcome');
// })->name('home');

$testingEndpointsEnabled = static fn (): bool => app()->environment(['local', 'testing'])
    && filter_var(env('E2E_ENABLE_TEST_ENDPOINTS', false), FILTER_VALIDATE_BOOL);

$authorizeTestingEndpoint = static function () use ($testingEndpointsEnabled): void {
    abort_unless($testingEndpointsEnabled(), 404);

    $configuredToken = (string) env('E2E_TEST_ENDPOINT_TOKEN', '');
    $requestToken = (string) request()->headers->get('X-E2E-Test-Token', '');

    abort_unless(strlen($configuredToken) >= 32, 404);
    abort_unless($requestToken !== '' && hash_equals($configuredToken, $requestToken), 404);
};

$assertDisposableTestingDatabase = static function (): void {
    abort_unless(filter_var(env('E2E_ALLOW_DATABASE_RESET', false), FILTER_VALIDATE_BOOL), 409, 'Database reset is not explicitly allowed.');

    $connectionName = (string) Config::get('database.default');
    $connection = (array) Config::get("database.connections.{$connectionName}", []);
    $host = (string) ($connection['host'] ?? '');
    $database = (string) ($connection['database'] ?? '');
    $username = (string) ($connection['username'] ?? '');

    abort_unless($connectionName === 'pgsql', 409, 'Database reset requires the pgsql connection.');
    abort_unless(in_array($host, ['postgres', 'postgres_test'], true), 409, 'Database reset requires the disposable compose host.');
    abort_unless(in_array($database, ['photon_e2e_db', 'laravel_test_db'], true), 409, 'Database reset requires the disposable compose database.');
    abort_unless($username === 'project_user', 409, 'Database reset requires the disposable compose user.');
};

Route::prefix('__testing')->group(function () use ($authorizeTestingEndpoint, $assertDisposableTestingDatabase): void {
    Route::post('/reset-database', function () use ($authorizeTestingEndpoint, $assertDisposableTestingDatabase) {
        $authorizeTestingEndpoint();
        $assertDisposableTestingDatabase();

        Artisan::call('migrate:fresh', [
            '--seed' => true,
            '--force' => true,
        ]);

        return response()->json([
            'ok' => true,
            'output' => trim(Artisan::output()),
        ]);
    })->withoutMiddleware([
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);

    Route::get('/request-counts', function () use ($authorizeTestingEndpoint) {
        $authorizeTestingEndpoint();

        $since = request()->query('since');
        $endpoints = collect((array) request()->query('endpoint'))
            ->filter(fn ($endpoint) => is_string($endpoint) && $endpoint !== '')
            ->values();
        $sinceTime = is_string($since) && $since !== ''
            ? Carbon::parse($since)
            : Carbon::createFromTimestamp(0);
        $logPath = storage_path('logs/laravel.log');
        $counts = $endpoints->mapWithKeys(fn (string $endpoint): array => [$endpoint => 0])->all();

        if (! File::exists($logPath)) {
            return response()->json($counts);
        }

        foreach (File::lines($logPath) as $line) {
            if (preg_match('/^\[(?<timestamp>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $matches) === 1) {
                try {
                    if (Carbon::parse($matches['timestamp'])->lt($sinceTime)) {
                        continue;
                    }
                } catch (Throwable) {
                    continue;
                }
            }

            foreach ($endpoints as $endpoint) {
                if (str_contains($line, $endpoint)) {
                    $counts[$endpoint]++;
                }
            }
        }

        return response()->json($counts);
    });

    Route::post('/profile-merge-strategies', function () use ($authorizeTestingEndpoint, $assertDisposableTestingDatabase) {
        $authorizeTestingEndpoint();
        $assertDisposableTestingDatabase();

        $profileId = DB::transaction(function () {
            $manager = app(\Init\Photon\Profiles\Services\WebsiteProfileManager::class);
            $actor = ['id' => 'merge-user', 'type' => 'user', 'label' => 'Merge User'];
            $profile = $manager->createProfile(
                'Integration Merge Profile',
                new \Init\Photon\Profiles\Data\WebsiteProfileSource('blank'),
                $actor,
                ['site' => ['settings' => ['design' => ['accentColor' => '#000000']]]],
                null,
                true,
            );
            $profileId = $profile['profile']['id'];

            $manager->createBranch($profileId, 'source-branch', $profile['revision']['id'], $actor);
            $manager->commitWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'main'),
                ['site' => ['settings' => ['design' => ['accentColor' => '#111111']]]],
                $actor,
                'Main update',
                ['paths' => ['site/settings/design/accentColor']],
            );
            $manager->commitWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'source-branch'),
                ['site' => ['settings' => ['design' => ['accentColor' => '#222222']]]],
                $actor,
                'Source update',
                ['paths' => ['site/settings/design/accentColor']],
            );
            $manualResolution = ['site' => ['settings' => ['design' => ['accentColor' => '#333333']]]];
            $manualPreview = $manager->previewMerge($profileId, 'source-branch', 'main', 'manual', $manualResolution);
            abort_unless(($manualPreview['hasChanges'] ?? false) === true, 500, 'Expected manual preview changes');

            $manager->mergeBranches(
                $profileId,
                'source-branch',
                'main',
                'manual',
                $manualResolution,
                $actor,
                'Manual merge',
                $manualPreview['changeSummary']['sourceRevisionId'],
                $manualPreview['changeSummary']['targetRevisionId'],
            );
            $resolvedManual = $manager->resolveWorkspace(new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'main'));
            abort_unless(($resolvedManual['snapshot']['site']['settings']['design']['accentColor'] ?? null) === '#333333', 500, 'Manual merge failed');

            $manager->createBranch($profileId, 'newest-branch', $resolvedManual['revision']['id'], $actor);
            $manager->commitWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'newest-branch'),
                ['site' => ['settings' => ['design' => ['accentColor' => '#444444']]]],
                $actor,
                'Older source',
                ['paths' => ['site/settings/design/accentColor']],
            );
            usleep(1200000);
            $manager->commitWorkspace(
                new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'main'),
                ['site' => ['settings' => ['design' => ['accentColor' => '#555555']]]],
                $actor,
                'Newer target',
                ['paths' => ['site/settings/design/accentColor']],
            );
            $previewNewest = $manager->previewMerge($profileId, 'newest-branch', 'main', 'take_newest_change');
            $manager->mergeBranches(
                $profileId,
                'newest-branch',
                'main',
                'take_newest_change',
                [],
                $actor,
                'Newest merge',
                $previewNewest['changeSummary']['sourceRevisionId'],
                $previewNewest['changeSummary']['targetRevisionId'],
            );
            $resolvedNewest = $manager->resolveWorkspace(new \Init\Photon\Profiles\Data\WebsiteProfileWorkspace($profileId, 'main'));
            abort_unless(($resolvedNewest['snapshot']['site']['settings']['design']['accentColor'] ?? null) === '#555555', 500, 'take_newest_change failed');

            return $profileId;
        });

        return response()->json(['ok' => true, 'profileId' => $profileId]);
    })->withoutMiddleware([
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);
});
