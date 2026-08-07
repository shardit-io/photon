<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Init\Photon\Http\Middleware\ResolvePhotonLocaleContext;
use Init\Photon\Site\Contracts\PhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\ComponentLibraryPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\DesignPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\InteractionsPhotonSiteSettingsExtension;
use Init\Photon\Site\Settings\InteractionSurfacesPhotonSiteSettingsExtension;
use Init\Photon\Workspace\PhotonWorkspace;
use Symfony\Component\HttpFoundation\Response;

final class PhotonDocumentsIsolationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ResolvePhotonLocaleContext::class, static fn (): object => new class
        {
            public function handle(Request $request, Closure $next): Response
            {
                return $next($request);
            }
        });

        $this->app->bind(
            DesignPhotonSiteSettingsExtension::class,
            static fn (): PhotonSiteSettingsExtension => self::staticExtension('design', [
                'bodyFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
                'headingFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
                'backgroundColor' => '#081321',
                'surfaceColor' => '#0f1b2d',
                'textColor' => '#f8fbff',
                'mutedTextColor' => '#94a3b8',
                'accentColor' => '#14b8a6',
                'borderColor' => 'rgba(148, 163, 184, 0.18)',
                'siteMaxWidth' => '1280px',
                'pageGutter' => '24px',
                'sectionGap' => '32px',
                'radius' => '24px',
                'headerOffset' => '0px',
            ]),
        );
        $this->app->bind(
            InteractionSurfacesPhotonSiteSettingsExtension::class,
            static fn (): PhotonSiteSettingsExtension => self::staticExtension('interactionSurfaces', [
                'instances' => [],
                'intents' => [],
                'toastTemplates' => [],
            ]),
        );
        $this->app->bind(
            InteractionsPhotonSiteSettingsExtension::class,
            static fn (): PhotonSiteSettingsExtension => self::staticExtension('interactions', [
                'actionInstances' => [],
                'triggerBindings' => [],
                'guardInstances' => [],
                'policies' => [],
                'canvasStageOverrides' => [],
            ]),
        );
        $this->app->bind(
            ComponentLibraryPhotonSiteSettingsExtension::class,
            static fn (): PhotonSiteSettingsExtension => self::staticExtension('componentLibrary', [
                'items' => [],
            ]),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function staticExtension(string $key, array $payload): PhotonSiteSettingsExtension
    {
        return new class($key, $payload) implements PhotonSiteSettingsExtension
        {
            /**
             * @param  array<string, mixed>  $payload
             */
            public function __construct(
                private readonly string $key,
                private readonly array $payload,
            ) {}

            public function key(): string
            {
                return $this->key;
            }

            /**
             * @return array<string, mixed>
             */
            public function resolve(PhotonWorkspace $workspace): array
            {
                return $this->payload;
            }

            public function persist(PhotonWorkspace $workspace, mixed $value): void {}
        };
    }
}
