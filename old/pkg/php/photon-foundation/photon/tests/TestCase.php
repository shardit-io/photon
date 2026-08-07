<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Photon\RootServiceProvider;
use Init\Spatie\MediaLibrary\TemporaryUploads\RootServiceProvider as TemporaryUploadsRootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\Support\Creation\ValidationStrategy;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

abstract class TestCase extends Orchestra
{
    private static bool $extraAutoloadersRegistered = false;

    protected function getEnvironmentSetUp($app): void
    {
        $this->registerExtraPackageAutoloaders();

        $dataConfigPath = __DIR__.'/../vendor/spatie/laravel-data/config/data.php';
        $dataConfig = is_file($dataConfigPath)
            ? require $dataConfigPath
            : [];

        $dataConfig['validation_strategy'] = ValidationStrategy::OnlyRequests->value;
        $dataConfig['structure_caching']['enabled'] = false;
        $dataConfig['structure_caching']['cache']['store'] = 'array';

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->testing_database_config());
        $app['config']->set('app.locale', 'en');
        $app['config']->set('app.fallback_locale', 'en');
        $app['config']->set('photon.manage_middleware', []);
        $app['config']->set('spatie-medialibrary-temporary-uploads.middleware', []);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.maintenance.driver', 'file');
        $app['config']->set('data', $dataConfig);
    }

    /**
     * @return array<string, mixed>
     */
    private function testing_database_config(): array
    {
        $driver = getenv('PHOTON_TEST_DB_CONNECTION') ?: 'sqlite';

        if ($driver === 'pgsql') {
            return [
                'driver' => 'pgsql',
                'host' => getenv('PHOTON_TEST_DB_HOST') ?: 'postgres_test',
                'port' => (int) (getenv('PHOTON_TEST_DB_PORT') ?: 5432),
                'database' => getenv('PHOTON_TEST_DB_DATABASE') ?: 'laravel_test_db',
                'username' => getenv('PHOTON_TEST_DB_USERNAME') ?: 'project_user',
                'password' => getenv('PHOTON_TEST_DB_PASSWORD') ?: 'secret',
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'schema' => 'public',
                'sslmode' => 'prefer',
            ];
        }

        return [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    protected function getPackageProviders($app): array
    {
        return [
            MediaLibraryServiceProvider::class,
            TemporaryUploadsRootServiceProvider::class,
            RootServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('photon_documents')) {
            Schema::create('photon_documents', function (Blueprint $table): void {
                $table->uuid('uuid')->nullable();
                $table->string('document_key');
                $table->string('locale')->default('en');
                $table->string('name');
                $table->string('route');
                $table->json('document');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('photon_site_settings')) {
            Schema::create('photon_site_settings', function (Blueprint $table): void {
                $table->string('setting_key')->primary();
                $table->json('payload');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('photon_workspace_values')) {
            Schema::create('photon_workspace_values', function (Blueprint $table): void {
                $table->string('workspace_key');
                $table->string('data_key');
                $table->json('payload');
                $table->timestamps();
                $table->primary(['workspace_key', 'data_key']);
            });
        }

        if (! Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }

        if (! Schema::hasTable('temporary_uploads')) {
            Schema::create('temporary_uploads', function (Blueprint $table): void {
                $table->uuid('uuid')->primary();
                $table->string('context')->nullable()->index();
                $table->json('metadata')->nullable();
                $table->string('uploaded_by_type')->nullable();
                $table->string('uploaded_by_id')->nullable()->index();
                $table->string('original_file_name');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->unsignedInteger('width')->nullable();
                $table->unsignedInteger('height')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('consumed_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('media')) {
            Schema::create('media', function (Blueprint $table): void {
                $table->id();
                $table->morphs('model');
                $table->uuid('uuid')->nullable()->unique();
                $table->string('collection_name');
                $table->string('name');
                $table->string('file_name');
                $table->string('mime_type')->nullable();
                $table->string('disk');
                $table->string('conversions_disk')->nullable();
                $table->unsignedBigInteger('size');
                $table->json('manipulations');
                $table->json('custom_properties');
                $table->json('generated_conversions');
                $table->json('responsive_images');
                $table->unsignedInteger('order_column')->nullable()->index();
                $table->nullableTimestamps();
            });
        }

    }

    private function registerExtraPackageAutoloaders(): void
    {
        if (self::$extraAutoloadersRegistered) {
            return;
        }

        $prefixes = [
            'Init\\Settings\\' => [
                dirname(__DIR__).'/../vendor/init/settings/src/',
                dirname(__DIR__).'/../../settings-foundation/settings/src/',
                '/home/user/rx/pkg/php/settings-foundation/settings/src/',
            ],
        ];

        spl_autoload_register(static function (string $class) use ($prefixes): void {
            foreach ($prefixes as $prefix => $baseDirs) {
                if (! str_starts_with($class, $prefix)) {
                    continue;
                }

                $relativeClass = substr($class, strlen($prefix));
                foreach ($baseDirs as $baseDir) {
                    $path = $baseDir.str_replace('\\', '/', $relativeClass).'.php';

                    if (is_file($path)) {
                        require_once $path;

                        return;
                    }
                }
            }
        });

        self::$extraAutoloadersRegistered = true;
    }
}
