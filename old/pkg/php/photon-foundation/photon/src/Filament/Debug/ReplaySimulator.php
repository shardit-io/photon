<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Debug;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Init\Photon\Filament\Operations\OperationFilamentAccess;
use Init\Photon\VersionedState\Rebuild\RebuildReplayRunner;
use Livewire\Attributes\Url;
use UnitEnum;

final class ReplaySimulator extends \Filament\Pages\Page
{
    use BuildsFallbackDebugUrl;

    protected static ?string $slug = 'debug/replay';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static ?string $navigationLabel = 'Replay simulator';

    protected static string|UnitEnum|null $navigationGroup = 'Photon Debug';

    protected static ?string $title = 'Replay simulator';

    protected ?string $subheading = 'Dry-run and start the registered rebuild lifecycle.';

    #[Url(as: 'type')]
    public ?string $type = null;

    #[Url(as: 'target')]
    public ?string $target = null;

    /**
     * @var array<string,mixed>|null
     */
    public ?array $startResult = null;

    public ?string $startError = null;

    public static function canAccess(): bool
    {
        return app(OperationFilamentAccess::class)->canManageAnyOperation();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    public static function url(?string $type = null, ?string $target = null): string
    {
        $parameters = [
            'type' => $type,
            'target' => $target,
        ];

        try {
            return static::getUrl($parameters);
        } catch (\Throwable) {
            return static::fallbackUrl('/debug/replay', $parameters);
        }
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/debug/replay-simulator.blade.php', [
            'page' => $this,
            'preview' => $this->resolvedPreview(),
        ]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function resolvedPreview(): ?array
    {
        if (! is_string($this->type) || trim($this->type) === '' || ! is_string($this->target) || trim($this->target) === '') {
            return null;
        }

        try {
            return app(RebuildReplayRunner::class)->preview($this->type, $this->target);
        } catch (\Throwable $exception) {
            return ['error' => $exception->getMessage()];
        }
    }

    public function startReplay(): void
    {
        $this->startResult = null;
        $this->startError = null;

        try {
            $this->startResult = app(RebuildReplayRunner::class)->start(
                (string) $this->type,
                (string) $this->target,
            );
        } catch (\Throwable $exception) {
            $this->startError = $exception->getMessage();
        }
    }
}
