<?php

declare(strict_types=1);

namespace Init\Photon\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Init\Photon\Filament\Audit\AuditLogPage;
use Init\Photon\Filament\Audit\PerActorView;
use Init\Photon\Filament\Audit\PerCorrelationTreeView;
use Init\Photon\Filament\Debug\CorrelationTreeViewer;
use Init\Photon\Filament\Debug\EventStreamViewer;
use Init\Photon\Filament\Debug\PerformanceDashboards;
use Init\Photon\Filament\Debug\ProjectorInspector;
use Init\Photon\Filament\Debug\ReplaySimulator;
use Init\Photon\Filament\Debug\SagaInspector;
use Init\Photon\Filament\Operations\OperationResource;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\Filament\Sagas\SagaMonitorResource;
use Init\Photon\Generated\GeneratedAggregateRegistry;

final class RootPlugin implements Plugin
{
    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return 'init-photon';
    }

    public function register(Panel $panel): void
    {
        $resources = [
            ReleaseResource::class,
            OperationResource::class,
            SagaMonitorResource::class,
        ];

        $definitions = GeneratedAggregateRegistry::validatedDefinitions(app());

        foreach ($definitions as $definition) {
            $resource = $definition['resource'] ?? null;

            if (
                is_string($resource)
                && $resource !== ''
                && (($definition['__register_resource'] ?? false) === true)
            ) {
                $resources[] = $resource;
            }
        }

        $panel->resources(array_values(array_unique($resources)));

        $panel->pages([
            EventStreamViewer::class,
            ReplaySimulator::class,
            ProjectorInspector::class,
            PerformanceDashboards::class,
            CorrelationTreeViewer::class,
            SagaInspector::class,
            AuditLogPage::class,
            PerActorView::class,
            PerCorrelationTreeView::class,
        ]);
    }

    public function boot(Panel $panel): void {}
}
