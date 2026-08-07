<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

abstract class IsolatedPhotonDocumentsTestCase extends TestCase
{
    protected function defineDatabaseMigrations(): void
    {
        // This documents smoke covers routing and registry behavior only; it
        // does not depend on the full package migration history.
    }

    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            PhotonDocumentsIsolationServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('photon_profile_views')) {
            Schema::create('photon_profile_views', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->string('status')->nullable();
                $table->string('active_branch')->nullable();
                $table->timestamps();
            });
        }
    }
}
