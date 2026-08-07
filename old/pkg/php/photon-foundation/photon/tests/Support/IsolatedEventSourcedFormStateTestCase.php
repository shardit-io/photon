<?php

declare(strict_types=1);

namespace Tests\Support;

use Init\Photon\Filament\FilamentServiceProvider;
use Init\Photon\Providers\FilamentBindingsServiceProvider;
use Init\Photon\Providers\TelemetryServiceProvider;
use Init\Photon\Providers\VersionedStateServiceProvider;
use Init\Spatie\MediaLibrary\TemporaryUploads\RootServiceProvider as TemporaryUploadsRootServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Tests\TestCase;

abstract class IsolatedEventSourcedFormStateTestCase extends TestCase
{
    protected function defineDatabaseMigrations(): void
    {
        // This regression harness exercises Filament/versioned-state form
        // coordination only; it does not need the full package migration set.
    }

    protected function getPackageProviders($app): array
    {
        return [
            MediaLibraryServiceProvider::class,
            TemporaryUploadsRootServiceProvider::class,
            TelemetryServiceProvider::class,
            VersionedStateServiceProvider::class,
            FilamentServiceProvider::class,
            FilamentBindingsServiceProvider::class,
        ];
    }
}
