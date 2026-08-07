<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Init\Photon\Filament\Audit\AuditFilamentAccess;
use Init\Photon\VersionedState\Telemetry\BudgetArtifactStore;
use UnitEnum;

final class PerformanceDashboards extends \Filament\Pages\Page
{
    protected static ?string $slug = 'debug/performance';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Performance';

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Performance dashboards';

    protected ?string $subheading = 'Visible budget-gate status from the latest perf-budget artifact.';

    public static function canAccess(): bool
    {
        return app(AuditFilamentAccess::class)->canManageAnyAuditLog();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/performance-dashboards.blade.php', [
            'page' => $this,
            'dashboard' => $this->resolvedDashboard(),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public function resolvedDashboard(): array
    {
        $artifact = app(BudgetArtifactStore::class)->inspect();
        $payload = is_array($artifact['payload'] ?? null) ? $artifact['payload'] : [];
        $budget = is_array($payload['budget'] ?? null) ? $payload['budget'] : null;
        $entries = is_array($budget['entries'] ?? null) ? $budget['entries'] : [];
        $scenarioErrors = is_array($payload['scenarioErrors'] ?? null) ? $payload['scenarioErrors'] : [];

        return [
            'artifact' => $artifact,
            'gate_status' => match ($artifact['state']) {
                'fresh' => ($budget['overallPassed'] ?? false) === true ? 'passed' : 'failed',
                'stale' => 'stale',
                'invalid' => 'invalid',
                default => 'missing',
            },
            'budget' => $budget,
            'entries' => $entries,
            'scenario_errors' => $scenarioErrors,
        ];
    }
}
