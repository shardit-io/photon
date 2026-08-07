<?php

namespace Tests\Support;

use Illuminate\Support\ServiceProvider;

class TestMigrationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom([
            __DIR__ . '/../../../taxonomy/database/migrations',
        ]);
    }
}
