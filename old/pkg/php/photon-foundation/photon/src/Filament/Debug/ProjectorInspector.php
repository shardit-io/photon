<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Init\Photon\Filament\Operations\OperationFilamentAccess;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Livewire\Attributes\Url;
use UnitEnum;

final class ProjectorInspector extends \Filament\Pages\Page
{
    use BuildsFallbackDebugUrl;

    protected static ?string $slug = 'debug/projectors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $navigationLabel = 'Projector inspector';

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Projector inspector';

    protected ?string $subheading = 'Projection registration, lag, and rebuild state.';

    #[Url(as: 'type')]
    public ?string $type = null;

    public static function canAccess(): bool
    {
        return app(OperationFilamentAccess::class)->canManageAnyOperation();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    public static function url(?string $type = null): string
    {
        $parameters = ['type' => $type];

        try {
            return static::getUrl($parameters);
        } catch (\Throwable) {
            return static::fallbackUrl('/debug/projectors', $parameters);
        }
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/projector-inspector.blade.php', [
            'page' => $this,
            'projector' => $this->resolvedProjector(),
        ]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function resolvedProjector(): ?array
    {
        if (! is_string($this->type) || trim($this->type) === '') {
            return null;
        }

        $definition = app(RebuildRegistry::class)->for($this->type);

        if ($definition === null) {
            return ['error' => sprintf('No rebuild definition is registered for [%s].', $this->type)];
        }

        $latestRebuild = DB::table(OperationalGuards::TABLE)
            ->where('projection_type', $this->type)
            ->orderByDesc('created_at')
            ->first();

        $operations = OperationView::query()
            ->where(function ($query) use ($latestRebuild): void {
                $query->where('parameters->projection_type', $this->type);

                if ($latestRebuild !== null) {
                    $query->orWhere('parameters->rebuild_operation_id', (string) $latestRebuild->rebuild_operation_id);
                }
            })
            ->orderByDesc('started_at')
            ->limit(5)
            ->get()
            ->map(fn (OperationView $operation): array => [
                'operation_id' => (string) $operation->getKey(),
                'kind' => (string) $operation->kind,
                'status' => (string) $operation->status,
                'started_at' => optional($operation->started_at)?->toAtomString(),
                'completed_at' => optional($operation->completed_at)?->toAtomString(),
            ])
            ->all();

        return [
            'type' => $definition->type(),
            'source_target' => $definition->sourceTarget(),
            'supported_targets' => $definition->supportedTargets(),
            'current_live_target' => $definition->currentLiveTarget(),
            'latest_rebuild' => $latestRebuild === null ? null : [
                'rebuild_operation_id' => (string) $latestRebuild->rebuild_operation_id,
                'phase' => (string) $latestRebuild->phase,
                'target' => (string) $latestRebuild->target,
                'source_target' => (string) $latestRebuild->source_target,
                'latest_lag_ms' => $latestRebuild->latest_lag_ms === null ? null : (int) $latestRebuild->latest_lag_ms,
                'alarm_reason' => $latestRebuild->alarm_reason === null ? null : (string) $latestRebuild->alarm_reason,
                'swap_operation_id' => $latestRebuild->swap_operation_id === null ? null : (string) $latestRebuild->swap_operation_id,
            ],
            'snapshot_mismatch_count' => DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
                ->where('projection_type', $this->type)
                ->count(),
            'operations' => $operations,
            'replay_targets' => array_map(
                fn (string $target): array => [
                    'target' => $target,
                    'replay_url' => ReplaySimulator::url(type: $definition->type(), target: $target),
                ],
                $definition->supportedTargets(),
            ),
        ];
    }
}
