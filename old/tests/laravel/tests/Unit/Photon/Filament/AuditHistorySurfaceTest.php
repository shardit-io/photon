<?php

declare(strict_types=1);

use App\Providers\Filament\AdminPanelProvider;
use Filament\Panel;
use Init\Photon\Filament\Audit\HistoryTab;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\VersionedState\Http\EnsureCorrelationId;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Settings\Filament\SettingsResource;
use Tests\TestCase;

uses(TestCase::class);

it('mounts shared history routes for record and singleton event-sourced resources', function (): void {
    $releasePages = ReleaseResource::getPages();
    $publicationPages = PublicationResource::getPages();
    $settingsPages = SettingsResource::getPages();

    expect(array_keys($releasePages))->toBe(['index', 'create', 'edit', 'history'])
        ->and(is_subclass_of($releasePages['history']->getPage(), HistoryTab::class))->toBeTrue()
        ->and(array_keys($publicationPages))->toBe(['index', 'create', 'edit', 'history'])
        ->and($publicationPages['history']->getPage())->toBe(\Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory::class)
        ->and(array_keys($settingsPages))->toBe(['edit', 'history'])
        ->and($settingsPages['history']->getPage())->toBe(\Init\Settings\Filament\Pages\SettingsRevisionHistory::class);
});

it('runs the admin panel through EnsureCorrelationId middleware', function (): void {
    $panel = (new AdminPanelProvider(app()))->panel(
        Panel::make()->default(),
    );

    expect($panel->getMiddleware())->toContain(EnsureCorrelationId::class);
});
