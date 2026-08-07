<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestingFilamentComponentManager;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $this->clearTestingBootstrapCaches();
        $this->ensureLocalEnvironmentFile();

        /** @var Application $app */
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('translatable.use_fallback', true);
        $app->singleton(
            \Filament\Support\Components\ComponentManager::class,
            static fn (): TestingFilamentComponentManager => new TestingFilamentComponentManager,
        );
        $app->scoped(
            \Filament\Support\Components\Contracts\ScopedComponentManager::class,
            static fn () => $app->make(\Filament\Support\Components\ComponentManager::class)->clone(),
        );
        $app->forgetInstance(\Filament\Support\Components\ComponentManager::class);
        $app->forgetInstance(\Filament\Support\Components\Contracts\ScopedComponentManager::class);

        return $app;
    }

    protected function clearTestingBootstrapCaches(): void
    {
        $base = realpath(__DIR__.'/..');
        if ($base) {
            foreach ([
                'bootstrap/cache/config.php',
                'bootstrap/cache/events.php',
                'bootstrap/cache/packages.php',
                'bootstrap/cache/routes.php',
                'bootstrap/cache/services.php',
                'bootstrap/cache/testing-config.php',
                'bootstrap/cache/testing-events.php',
                'bootstrap/cache/testing-packages.php',
                'bootstrap/cache/testing-routes.php',
                'bootstrap/cache/testing-services.php',
            ] as $relativePath) {
                $path = $base.'/'.$relativePath;

                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    protected function ensureLocalEnvironmentFile(): void
    {
        $appRoot = dirname(__DIR__);
        $envPath = $appRoot.'/.env';
        $examplePath = $appRoot.'/.env.example';

        if (! is_file($envPath) && is_file($examplePath)) {
            copy($examplePath, $envPath);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && $this->app !== null) {
            if ($this->app->resolved('livewire')) {
                $this->app->make('livewire')->flushState();
            }

            if ($this->app->resolved('filament')) {
                $this->app->make('filament')->setCurrentPanel(null);
            }

            if ($this->app->resolved(\Filament\PanelRegistry::class)) {
                $panelRegistry = $this->app->make(\Filament\PanelRegistry::class);

                foreach ($panelRegistry->all() as $panel) {
                    $panel->clearCachedComponents();
                }

                $panelRegistry->panels = [];
                $panelRegistry->defaultPanel = null;
            }

            if (class_exists(\Livewire\Volt\CompileContext::class)) {
                \Livewire\Volt\CompileContext::flush();
            }

            if ($this->app->resolved(\Filament\Support\Components\ComponentManager::class)) {
                $this->resetFilamentComponentManager(
                    $this->app->make(\Filament\Support\Components\ComponentManager::class),
                );
            }

            if ($this->app->resolved(\Filament\Support\Components\Contracts\ScopedComponentManager::class)) {
                $this->resetFilamentComponentManager(
                    $this->app->make(\Filament\Support\Components\Contracts\ScopedComponentManager::class),
                );
            }

            $this->app->forgetScopedInstances();
            $this->app->forgetInstance('filament');
            $this->app->forgetInstance(\Filament\PanelRegistry::class);
            $this->app->forgetInstance(\Filament\Support\Components\ComponentManager::class);
            $this->app->forgetInstance(\Filament\Support\Components\Contracts\ScopedComponentManager::class);
        }

        try {
            parent::tearDown();
        } finally {
            gc_collect_cycles();

            if (function_exists('gc_mem_caches')) {
                gc_mem_caches();
            }
        }
    }

    private function resetFilamentComponentManager(object $manager): void
    {
        (function (): void {
            $this->configurations = [];
            $this->importantConfigurations = [];
            $this->methodCache = [];
        })->call($manager);
    }
}
