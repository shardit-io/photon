<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Init\Photon\Filament\Sagas\SagaFilamentAccess;
use Init\Photon\VersionedState\Inspection\InspectionNormalizer;
use Init\Photon\VersionedState\Sagas\SagaInspectionQuery;
use Livewire\Attributes\Url;
use UnitEnum;

final class SagaInspector extends \Filament\Pages\Page
{
    use BuildsFallbackDebugUrl;

    protected static ?string $slug = 'debug/sagas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Saga inspector';

    protected ?string $subheading = 'Persisted Photon saga state with optional Temporal Web deep links.';

    #[Url(as: 'saga_key')]
    public ?string $sagaKey = null;

    public static function canAccess(): bool
    {
        return app(SagaFilamentAccess::class)->canManageAnySaga();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function url(?string $saga_key = null): string
    {
        $parameters = ['saga_key' => $saga_key];

        try {
            return static::getUrl($parameters);
        } catch (\Throwable) {
            return static::fallbackUrl('/debug/sagas', $parameters);
        }
    }

    public function getTitle(): string
    {
        return sprintf('Saga inspector · %s', $this->sagaKey ?? 'missing');
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/saga-inspector.blade.php', [
            'page' => $this,
            'saga' => $this->resolvedSaga(),
        ]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function resolvedSaga(): ?array
    {
        if (! is_string($this->sagaKey) || trim($this->sagaKey) === '') {
            return null;
        }

        $record = app(SagaInspectionQuery::class)->find($this->sagaKey);

        if ($record === null) {
            return ['error' => sprintf('Saga [%s] was not found.', $this->sagaKey)];
        }

        return app(InspectionNormalizer::class)->sagaRecord($record);
    }
}
