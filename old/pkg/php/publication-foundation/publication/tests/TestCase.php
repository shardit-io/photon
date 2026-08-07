<?php

namespace Tests;

use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Init\Photon\RootServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use PDO;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

abstract class TestCase extends Orchestra
{
    private string $testSchema;

    protected function defineEnvironment($app): void
    {
        $this->testSchema = $this->resolveTestSchema();
        $defaultConnection = env('DB_CONNECTION', 'sqlite');

        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('app.locale', 'ru');
        $app['config']->set('app.fallback_locale', 'ru');
        $app['config']->set('translatable.locales', ['ru', 'en']);
        $app['config']->set('translatable.use_fallback', true);
        $app['config']->set('publication.public_api.enabled', true);
        $app['config']->set('database.default', $defaultConnection);
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', 'postgres'),
            'port' => (int) env('DB_PORT', 5432),
            'database' => env('DB_DATABASE', 'publication_test'),
            'username' => env('DB_USERNAME', 'publication'),
            'password' => env('DB_PASSWORD', 'publication'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => $this->testSchema,
            'sslmode' => 'prefer',
        ]);
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('filesystems.default', 'public');
        $app['config']->set('filesystems.disks.public', [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => '/storage',
            'visibility' => 'public',
        ]);
        $app['config']->set('media-library.media_model', Media::class);
        $app['config']->set('media-library.disk_name', 'public');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');
    }

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            \Init\Core\Database\RootServiceProvider::class,
            \Init\Core\Support\RootServiceProvider::class,
            RootServiceProvider::class,
            \Init\Spatie\MediaLibrary\RootServiceProvider::class,
            \Init\Comment\RootServiceProvider::class,
            \Init\Core\FeatureManager\RootServiceProvider::class,
            \Init\Core\Filament\RootServiceProvider::class,
            \Init\VisitorSession\RootServiceProvider::class,
            \Init\Reaction\RootServiceProvider::class,
            \Init\Settings\RootServiceProvider::class,
            \Init\Taxonomy\RootServiceProvider::class,
            \Init\View\RootServiceProvider::class,
            \Init\Publication\RootServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('config:clear');
        $this->artisan('cache:clear');
        $this->app['view']->share('errors', new ViewErrorBag);
    }

    protected function defineDatabaseMigrations(): void
    {
        if ($this->app['config']->get('database.default') === 'pgsql') {
            $this->resetTestSchema();
            Artisan::call('migrate:fresh', ['--database' => 'pgsql', '--force' => true]);
            $this->app[Kernel::class]->setArtisan(null);

            return;
        }

        Artisan::call('migrate:fresh', ['--database' => 'sqlite', '--force' => true]);
        $this->app[Kernel::class]->setArtisan(null);
    }

    protected function tearDown(): void
    {
        if ($this->app['config']->get('database.default') === 'pgsql') {
            DB::disconnect('pgsql');
            DB::purge('pgsql');
            $this->dropTestSchema();
        } else {
            DB::disconnect('sqlite');
            DB::purge('sqlite');
        }

        parent::tearDown();
    }

    private function resolveTestSchema(): string
    {
        $configured = env('PUBLICATION_TEST_SCHEMA');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return sprintf('publication_test_%d_%s', getmypid(), bin2hex(random_bytes(4)));
    }

    private function resetTestSchema(): void
    {
        $pdo = $this->adminConnection();
        $schema = $this->quoteIdentifier($this->testSchema);

        $pdo->exec(sprintf('DROP SCHEMA IF EXISTS %s CASCADE', $schema));
        $pdo->exec(sprintf('CREATE SCHEMA %s', $schema));

        DB::purge('pgsql');
        DB::reconnect('pgsql');
        DB::statement(sprintf('SET search_path TO %s', $schema));
    }

    private function dropTestSchema(): void
    {
        if (! isset($this->app)) {
            return;
        }

        $pdo = $this->adminConnection();
        $pdo->exec(sprintf('DROP SCHEMA IF EXISTS %s CASCADE', $this->quoteIdentifier($this->testSchema)));
    }

    private function adminConnection(): PDO
    {
        /** @var array{host: string, port: int, database: string, username: string, password: string, sslmode: string} $config */
        $config = $this->app['config']->get('database.connections.pgsql');

        return new PDO(
            sprintf(
                'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['sslmode'],
            ),
            $config['username'],
            $config['password'],
        );
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
