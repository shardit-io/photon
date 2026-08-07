<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Photon\Filament\Audit\HistoryTab;
use Init\Photon\Filament\Releases\ReleaseResource;

uses(RefreshDatabase::class);

it('auto-registers the shared history page for event-sourced resources that only declare their lifecycle pages', function (): void {
    $pages = ReleaseResource::getPages();
    $historyPage = $pages['history']->getPage();

    expect(array_keys($pages))->toBe(['index', 'create', 'edit', 'history'])
        ->and(is_subclass_of($historyPage, HistoryTab::class))->toBeTrue();
});
