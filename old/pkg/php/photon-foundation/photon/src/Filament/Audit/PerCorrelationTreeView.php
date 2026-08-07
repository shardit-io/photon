<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use UnitEnum;

final class PerCorrelationTreeView extends Page
{
    protected static ?string $slug = 'audits/correlations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $title = 'Correlation trace';

    protected ?string $subheading = 'Request-level lineage across commands and events.';

    #[Url(as: 'correlation_id')]
    public ?string $correlationId = null;

    #[Url(as: 'event_id')]
    public ?string $eventId = null;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return app(AuditFilamentAccess::class)->canManageAnyAuditLog();
    }

    public static function url(?string $correlation_id = null, ?string $event_id = null): string
    {
        try {
            return static::getUrl([
                'correlation_id' => $correlation_id,
                'event_id' => $event_id,
            ]);
        } catch (RouteNotFoundException) {
            return '#';
        }
    }

    public function getTitle(): string
    {
        return sprintf('Correlation trace · %s', $this->correlationId ?? 'missing correlation');
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/audit/per-correlation-tree.blade.php', [
            'correlation' => $this->resolvedCorrelation(),
        ]);
    }

    /**
     * @return array{id:?string,selected:?AuditEntry,count:int,roots:list<array<string, mixed>>}
     */
    public function resolvedCorrelation(): array
    {
        if (! is_string($this->correlationId) || trim($this->correlationId) === '') {
            return [
                'id' => null,
                'selected' => null,
                'count' => 0,
                'roots' => [],
            ];
        }

        return app(\Init\Photon\VersionedState\Audit\AuditQuery::class)->inspectCorrelation(
            correlationId: $this->correlationId,
            selectedEventId: $this->eventId,
        );
    }
}
