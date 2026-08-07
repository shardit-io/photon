<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Init\Photon\Filament\Audit\AuditFilamentAccess;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;
use Init\Photon\VersionedState\Sagas\SagaInspectionQuery;
use Livewire\Attributes\Url;
use UnitEnum;

final class CorrelationTreeViewer extends \Filament\Pages\Page
{
    use BuildsFallbackDebugUrl;

    protected static ?string $slug = 'debug/correlations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Correlation tree';

    protected ?string $subheading = 'Request-level causation and saga trace.';

    #[Url(as: 'correlation_id')]
    public ?string $correlationId = null;

    #[Url(as: 'event_id')]
    public ?string $eventId = null;

    public static function canAccess(): bool
    {
        return app(AuditFilamentAccess::class)->canManageAnyAuditLog();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function url(?string $correlation_id = null, ?string $event_id = null): string
    {
        $parameters = [
            'correlation_id' => $correlation_id,
            'event_id' => $event_id,
        ];

        try {
            return static::getUrl($parameters);
        } catch (\Throwable) {
            return static::fallbackUrl('/debug/correlations', $parameters);
        }
    }

    public function getTitle(): string
    {
        return sprintf('Correlation tree · %s', $this->correlationId ?? 'missing');
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/correlation-tree-viewer.blade.php', [
            'page' => $this,
            'correlation' => $this->resolvedCorrelation(),
        ]);
    }

    /**
     * @return array{id:?string,count:int,selected:?array<string,mixed>,roots:list<array<string,mixed>>,sagas:list<array<string,mixed>>}
     */
    public function resolvedCorrelation(): array
    {
        if (! is_string($this->correlationId) || trim($this->correlationId) === '') {
            return [
                'id' => null,
                'count' => 0,
                'selected' => null,
                'roots' => [],
                'sagas' => [],
            ];
        }

        $inspection = app(AuditQuery::class)->inspectCorrelation($this->correlationId, $this->eventId);
        $normalizer = app(InspectionNormalizer::class);
        $sagas = app(SagaInspectionQuery::class)->forCorrelation($this->correlationId);

        return [
            'id' => $inspection['id'],
            'count' => $inspection['count'],
            'selected' => $inspection['selected'] === null ? null : $normalizer->auditEntry($inspection['selected']),
            'roots' => array_map(
                static fn (array $node): array => $normalizer->correlationNode($node),
                $inspection['roots'],
            ),
            'sagas' => array_map(
                static fn ($record): array => [
                    ...$normalizer->sagaRecord($record),
                    'url' => SagaInspector::url(saga_key: (string) $record->saga->getKey()),
                ],
                $sagas,
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    public function treeHtml(array $nodes): HtmlString
    {
        $html = '';

        foreach ($nodes as $node) {
            $html .= view()->file(__DIR__.'/../../../resources/views/filament/debug/_correlation-node.blade.php', [
                'page' => $this,
                'node' => $node,
            ])->render();
        }

        return new HtmlString($html);
    }
}
