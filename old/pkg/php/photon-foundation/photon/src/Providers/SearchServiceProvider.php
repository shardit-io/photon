<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\ServiceProvider;
use Init\Photon\Search\Services\PhotonSearchService;
use Init\Photon\Search\Services\PhotonSearchTextExtractor;

/**
 * Search and indexing services.
 */
class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PhotonSearchTextExtractor::class);
        $this->app->singleton(PhotonSearchService::class);
    }
}
